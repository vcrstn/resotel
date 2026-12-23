<?php

namespace Tests\Feature\Dashboard;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionType;
use App\Enums\ReservationRoomStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Enums\UserRole;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        // Sunday, Dec 20, 2026 14:00 Asia/Manila (current week: Mon Dec 14 - Sun Dec 20)
        Carbon::setTestNow(Carbon::create(2026, 12, 20, 14, 0, 0, 'Asia/Manila'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function createUserWithRole(UserRole $roleEnum): User
    {
        return User::factory()->create([
            'role' => $roleEnum->value,
            'is_active' => true,
        ]);
    }

    public function test_unauthenticated_user_cannot_access_dashboard(): void
    {
        $this->getJson('/api/dashboard')->assertUnauthorized();
    }

    public function test_admin_manager_and_front_desk_can_access_dashboard(): void
    {
        foreach ([UserRole::ADMIN, UserRole::MANAGER, UserRole::FRONT_DESK] as $roleEnum) {
            Sanctum::actingAs($this->createUserWithRole($roleEnum));

            $this->getJson('/api/dashboard')
                ->assertOk()
                ->assertJsonStructure([
                    'kpis' => [
                        'total_rooms',
                        'operational_rooms',
                        'total_reservations',
                        'total_guests',
                        'total_revenue',
                        'deltas' => ['rooms', 'reservations', 'guests', 'revenue'],
                    ],
                    'reservation_overview' => [
                        'period',
                        'timezone',
                        'current_legend',
                        'previous_legend',
                        'labels',
                        'current',
                        'previous',
                        'current_total',
                        'previous_total',
                        'delta_percent',
                        'current_range' => ['start', 'end'],
                        'previous_range' => ['start', 'end'],
                    ],
                    'room_availability' => [
                        'available',
                        'occupied',
                        'cleaning',
                        'maintenance',
                        'inactive',
                        'total',
                        'operational_total',
                        'available_percentage',
                    ],
                    'recent_reservations',
                ]);
        }
    }

    public function test_dashboard_rejects_invalid_period_parameter(): void
    {
        Sanctum::actingAs($this->createUserWithRole(UserRole::ADMIN));

        $this->getJson('/api/dashboard?period=quarter')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['period']);
    }

    public function test_dashboard_computes_room_availability_financial_net_revenue_and_recent_reservations(): void
    {
        $admin = $this->createUserWithRole(UserRole::ADMIN);
        Sanctum::actingAs($admin);

        $roomType = RoomType::query()->create([
            'name' => 'Deluxe King',
            'base_price' => 3000.00,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        // 2 available, 1 occupied, 1 cleaning, 1 maintenance => 5 operational; + 1 inactive => 6 total
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '101', 'floor' => 1, 'status' => RoomStatus::AVAILABLE]);
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '102', 'floor' => 1, 'status' => RoomStatus::AVAILABLE]);
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '103', 'floor' => 1, 'status' => RoomStatus::OCCUPIED]);
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '104', 'floor' => 1, 'status' => RoomStatus::CLEANING]);
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '105', 'floor' => 1, 'status' => RoomStatus::MAINTENANCE]);
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '106', 'floor' => 1, 'status' => RoomStatus::INACTIVE]);

        $guest = Guest::query()->create([
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'email' => 'maria@example.com',
            'phone' => '+63 912 345 6789',
        ]);

        // Create 6 reservations so we can verify recent_reservations returns strictly the 5 most recent
        $reservations = [];
        for ($i = 1; $i <= 6; $i++) {
            $res = Reservation::query()->create([
                'reservation_code' => sprintf('RSV-2026-%04d', $i),
                'primary_guest_id' => $guest->id,
                'check_in_date' => '2026-12-'.str_pad((string) (13 + $i), 2, '0', STR_PAD_LEFT),
                'check_out_date' => '2026-12-'.str_pad((string) (14 + $i), 2, '0', STR_PAD_LEFT),
                'guests_count' => 2,
                'status' => ReservationStatus::CONFIRMED,
                'payment_status' => PaymentStatus::UNPAID,
                'preferred_payment_method' => PaymentMethod::CARD,
                'total_amount' => 3000.00,
                'created_by' => $admin->id,
            ]);
            ReservationRoom::query()->create([
                'reservation_id' => $res->id,
                'room_type_id' => $roomType->id,
                'rate_per_night' => 3000.00,
                'subtotal' => 3000.00,
                'status' => ReservationRoomStatus::RESERVED,
            ]);
            $reservations[] = $res;
        }

        // Financial accuracy:
        // +5000.50 completed payment, -1250.25 completed refund, +9999.00 voided payment (excluded)
        // Expected authoritative net revenue: 3750.25
        Payment::query()->create([
            'payment_code' => 'PAY-2026-0001',
            'reservation_id' => $reservations[0]->id,
            'guest_id' => $guest->id,
            'transaction_type' => PaymentTransactionType::PAYMENT,
            'method' => PaymentMethod::CARD,
            'amount' => 5000.50,
            'status' => PaymentRecordStatus::COMPLETED,
            'paid_at' => Carbon::create(2026, 12, 18, 10, 0, 0, 'Asia/Manila')->setTimezone(config('app.timezone')),
            'received_by' => $admin->id,
        ]);

        Payment::query()->create([
            'payment_code' => 'REF-2026-0001',
            'reservation_id' => $reservations[0]->id,
            'guest_id' => $guest->id,
            'transaction_type' => PaymentTransactionType::REFUND,
            'method' => PaymentMethod::CARD,
            'amount' => 1250.25,
            'status' => PaymentRecordStatus::COMPLETED,
            'paid_at' => Carbon::create(2026, 12, 19, 10, 0, 0, 'Asia/Manila')->setTimezone(config('app.timezone')),
            'received_by' => $admin->id,
        ]);

        Payment::query()->create([
            'payment_code' => 'PAY-2026-0002',
            'reservation_id' => $reservations[1]->id,
            'guest_id' => $guest->id,
            'transaction_type' => PaymentTransactionType::PAYMENT,
            'method' => PaymentMethod::CASH,
            'amount' => 9999.00,
            'status' => PaymentRecordStatus::VOIDED,
            'paid_at' => Carbon::create(2026, 12, 19, 12, 0, 0, 'Asia/Manila')->setTimezone(config('app.timezone')),
            'received_by' => $admin->id,
            'voided_at' => Carbon::create(2026, 12, 19, 12, 30, 0, 'Asia/Manila')->setTimezone(config('app.timezone')),
            'voided_by' => $admin->id,
            'void_reason' => 'Duplicate entry',
        ]);

        $response = $this->getJson('/api/dashboard?period=week')->assertOk();

        $response->assertJsonPath('kpis.total_rooms', 6);
        $response->assertJsonPath('kpis.operational_rooms', 5);
        $response->assertJsonPath('kpis.total_reservations', 6);
        $response->assertJsonPath('kpis.total_guests', 1);
        $this->assertEquals(3750.25, $response->json('kpis.total_revenue'));

        // Zero previous-month records => deltas must be null (safe undefined comparison)
        $this->assertNull($response->json('kpis.deltas.reservations'));
        $this->assertNull($response->json('kpis.deltas.revenue'));

        // Room availability: 2 available / 5 operational = 40.0%
        $response->assertJsonPath('room_availability.available', 2);
        $response->assertJsonPath('room_availability.occupied', 1);
        $response->assertJsonPath('room_availability.cleaning', 1);
        $response->assertJsonPath('room_availability.maintenance', 1);
        $response->assertJsonPath('room_availability.inactive', 1);
        $response->assertJsonPath('room_availability.operational_total', 5);
        $this->assertEquals(40.0, $response->json('room_availability.available_percentage'));

        // 5 most recent reservations returned (excluding oldest RSV-2026-0001)
        $recent = $response->json('recent_reservations');
        $this->assertCount(5, $recent);
        $this->assertSame('RSV-2026-0006', $recent[0]['reservation_code']);
        $this->assertSame('RSV-2026-0002', $recent[4]['reservation_code']);
    }

    public function test_dashboard_aggregates_week_month_and_year_periods_using_manila_boundaries(): void
    {
        $admin = $this->createUserWithRole(UserRole::ADMIN);
        Sanctum::actingAs($admin);

        $guest = Guest::query()->create([
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'phone' => '+63 917 000 0001',
        ]);

        // Current week (Mon Dec 14 - Sun Dec 20, 2026): 2 on Mon Dec 14, 1 on Sun Dec 20
        // Previous week (Mon Dec 7 - Sun Dec 13, 2026): 1 on Wed Dec 9
        // Previous month (Nov 2026): 2 on Nov 10 (Wk 2)
        // Previous year (2025): 1 on Dec 5, 2025
        $dates = [
            '2026-12-14',
            '2026-12-14',
            '2026-12-20',
            '2026-12-09',
            '2026-11-10',
            '2026-11-10',
            '2025-12-05',
        ];

        foreach ($dates as $idx => $checkIn) {
            Reservation::query()->create([
                'reservation_code' => sprintf('RSV-PRD-%03d', $idx + 1),
                'primary_guest_id' => $guest->id,
                'check_in_date' => $checkIn,
                'check_out_date' => Carbon::createFromFormat('Y-m-d', $checkIn)->addDay()->toDateString(),
                'guests_count' => 1,
                'status' => ReservationStatus::CONFIRMED,
                'payment_status' => PaymentStatus::UNPAID,
                'preferred_payment_method' => PaymentMethod::CASH,
                'total_amount' => 1500.00,
                'created_by' => $admin->id,
            ]);
        }

        // Week check
        $weekRes = $this->getJson('/api/dashboard?period=week')->assertOk();
        $weekRes->assertJsonPath('reservation_overview.period', 'week');
        $weekRes->assertJsonPath('reservation_overview.timezone', 'Asia/Manila');
        $weekRes->assertJsonPath('reservation_overview.current_range.start', '2026-12-14');
        $weekRes->assertJsonPath('reservation_overview.current_range.end', '2026-12-20');
        $weekRes->assertJsonPath('reservation_overview.previous_range.start', '2026-12-07');
        $weekRes->assertJsonPath('reservation_overview.previous_range.end', '2026-12-13');
        $weekRes->assertJsonPath('reservation_overview.current', [2, 0, 0, 0, 0, 0, 1]);
        $weekRes->assertJsonPath('reservation_overview.previous', [0, 0, 1, 0, 0, 0, 0]);
        $weekRes->assertJsonPath('reservation_overview.current_total', 3);
        $weekRes->assertJsonPath('reservation_overview.previous_total', 1);
        $this->assertEquals(200.0, $weekRes->json('reservation_overview.delta_percent'));

        // Month check (Dec 2026 has 4 total: Dec 9 [Wk 2], Dec 14 x2 [Wk 2], Dec 20 [Wk 3]; Nov 2026 has 2 in Wk 2)
        $monthRes = $this->getJson('/api/dashboard?period=month')->assertOk();
        $monthRes->assertJsonPath('reservation_overview.labels', ['Wk 1', 'Wk 2', 'Wk 3', 'Wk 4', 'Wk 5']);
        $monthRes->assertJsonPath('reservation_overview.current', [0, 3, 1, 0, 0]);
        $monthRes->assertJsonPath('reservation_overview.previous', [0, 2, 0, 0, 0]);
        $this->assertEquals(100.0, $monthRes->json('reservation_overview.delta_percent'));
        // Monthly KPI delta for reservations: 4 vs 2 => +100%
        $this->assertEquals(100.0, $monthRes->json('kpis.deltas.reservations'));

        // Year check (2026: Nov=2, Dec=4 => 6; 2025: Dec=1 => 1)
        $yearRes = $this->getJson('/api/dashboard?period=year')->assertOk();
        $this->assertCount(12, $yearRes->json('reservation_overview.labels'));
        $yearRes->assertJsonPath('reservation_overview.current.10', 2);
        $yearRes->assertJsonPath('reservation_overview.current.11', 4);
        $yearRes->assertJsonPath('reservation_overview.previous.11', 1);
        $yearRes->assertJsonPath('reservation_overview.current_total', 6);
        $yearRes->assertJsonPath('reservation_overview.previous_total', 1);
    }

    public function test_dashboard_recent_reservations_and_nested_guest_resources_enforce_least_privilege_pii_exposure(): void
    {
        $guest = Guest::query()->create([
            'first_name' => 'Elena',
            'last_name' => 'Reyes',
            'email' => 'elena.pii@example.com',
            'phone' => '+63 917 555 0001',
            'address' => '123 Ayala Ave, Makati City',
            'id_type' => 'Passport',
            'id_number' => 'P9988776A',
            'notes' => 'VIP sensitive internal note',
        ]);

        $reservation = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-PII1',
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 1,
            'status' => ReservationStatus::CONFIRMED,
            'payment_status' => PaymentStatus::UNPAID,
            'total_amount' => 5000.00,
        ]);

        // 1) Dashboard recent_reservations omits sensitive guest PII across Admin, Manager, and Front Desk
        foreach ([UserRole::ADMIN, UserRole::MANAGER, UserRole::FRONT_DESK] as $roleEnum) {
            Sanctum::actingAs($this->createUserWithRole($roleEnum));

            $dash = $this->getJson('/api/dashboard')->assertOk();
            $dash->assertJsonPath('recent_reservations.0.primary_guest.full_name', 'Elena Reyes')
                ->assertJsonMissingPath('recent_reservations.0.primary_guest.id_type')
                ->assertJsonMissingPath('recent_reservations.0.primary_guest.id_number')
                ->assertJsonMissingPath('recent_reservations.0.primary_guest.address')
                ->assertJsonMissingPath('recent_reservations.0.primary_guest.notes')
                ->assertJsonMissingPath('recent_reservations.0.guests');
        }

        // 2) On /api/reservations/{id}, user WITH guests.view receives full guest details
        $frontDesk = $this->createUserWithRole(UserRole::FRONT_DESK);
        Sanctum::actingAs($frontDesk);

        $this->getJson("/api/reservations/{$reservation->id}")
            ->assertOk()
            ->assertJsonPath('data.primary_guest.id_number', 'P9988776A')
            ->assertJsonPath('data.primary_guest.address', '123 Ayala Ave, Makati City')
            ->assertJsonPath('data.primary_guest.notes', 'VIP sensitive internal note');

        // 3) Revoking guests.view hides sensitive guest PII in nested ReservationResource while preserving name/contact
        $fdRole = Role::query()->where('slug', UserRole::FRONT_DESK->value)->firstOrFail();
        $guestsView = Permission::query()->where('name', 'guests.view')->firstOrFail();
        $fdRole->permissions()->detach($guestsView->id);
        $frontDesk->flushPermissionCache();

        $this->getJson("/api/reservations/{$reservation->id}")
            ->assertOk()
            ->assertJsonPath('data.primary_guest.full_name', 'Elena Reyes')
            ->assertJsonMissingPath('data.primary_guest.id_type')
            ->assertJsonMissingPath('data.primary_guest.id_number')
            ->assertJsonMissingPath('data.primary_guest.address')
            ->assertJsonMissingPath('data.primary_guest.notes');
    }
}
