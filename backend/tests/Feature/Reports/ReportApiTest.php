<?php

namespace Tests\Feature\Reports;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionType;
use App\Enums\ReservationRoomStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Enums\UserRole;
use App\Models\ActivityLog;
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

class ReportApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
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

    public function test_unauthenticated_and_front_desk_users_are_denied_report_access(): void
    {
        $this->getJson('/api/reports/reservations')->assertUnauthorized();
        $this->getJson('/api/reports/reservations/export')->assertUnauthorized();

        Sanctum::actingAs($this->createUserWithRole(UserRole::FRONT_DESK));

        $this->getJson('/api/reports/reservations')->assertForbidden();
        $this->getJson('/api/reports/revenue')->assertForbidden();
        $this->getJson('/api/reports/occupancy')->assertForbidden();
        $this->getJson('/api/reports/guests')->assertForbidden();
        $this->getJson('/api/reports/reservations/export')->assertForbidden();
    }

    public function test_export_authorization_is_enforced_independently_of_reports_view(): void
    {
        $manager = $this->createUserWithRole(UserRole::MANAGER);
        $managerRole = Role::query()->where('slug', UserRole::MANAGER->value)->firstOrFail();
        $exportPermission = Permission::query()->where('name', 'reports.export')->firstOrFail();
        $managerRole->permissions()->detach($exportPermission->id);
        $manager->flushPermissionCache();

        Sanctum::actingAs($manager);

        $this->getJson('/api/reports/reservations')->assertOk();
        $this->getJson('/api/reports/reservations/export')->assertForbidden();
    }

    public function test_reservations_report_filters_by_date_returns_summary_breakdown_pagination_and_export(): void
    {
        $manager = $this->createUserWithRole(UserRole::MANAGER);
        Sanctum::actingAs($manager);

        $guest = Guest::query()->create([
            'first_name' => 'Elena',
            'last_name' => 'Reyes',
            'email' => 'elena@example.com',
            'phone' => '+63 917 111 2222',
        ]);

        $statuses = [
            ['code' => 'RSV-R-001', 'date' => '2026-12-10', 'status' => ReservationStatus::CONFIRMED],
            ['code' => 'RSV-R-002', 'date' => '2026-12-12', 'status' => ReservationStatus::CHECKED_IN],
            ['code' => 'RSV-R-003', 'date' => '2026-12-15', 'status' => ReservationStatus::CHECKED_OUT],
            ['code' => 'RSV-R-004', 'date' => '2026-12-16', 'status' => ReservationStatus::PENDING],
            ['code' => 'RSV-R-005', 'date' => '2026-12-17', 'status' => ReservationStatus::CANCELLED],
            ['code' => 'RSV-R-006', 'date' => '2026-12-18', 'status' => ReservationStatus::NO_SHOW],
            // Outside date range (Nov 2026)
            ['code' => 'RSV-R-OUT', 'date' => '2026-11-01', 'status' => ReservationStatus::CONFIRMED],
        ];

        foreach ($statuses as $item) {
            Reservation::query()->create([
                'reservation_code' => $item['code'],
                'primary_guest_id' => $guest->id,
                'check_in_date' => $item['date'],
                'check_out_date' => Carbon::createFromFormat('Y-m-d', $item['date'])->addDays(2)->toDateString(),
                'guests_count' => 2,
                'status' => $item['status'],
                'payment_status' => PaymentStatus::UNPAID,
                'preferred_payment_method' => PaymentMethod::CARD,
                'total_amount' => 4000.00,
                'created_by' => $manager->id,
            ]);
        }

        $res = $this->getJson('/api/reports/reservations?date_from=2026-12-01&date_to=2026-12-20&per_page=2')
            ->assertOk()
            ->assertJsonStructure(['meta_period', 'summary', 'series', 'breakdown', 'data', 'links', 'meta']);

        $res->assertJsonPath('summary.total', 6);
        $res->assertJsonPath('summary.confirmed', 1);
        $res->assertJsonPath('summary.checked_in', 1);
        $res->assertJsonPath('summary.checked_out', 1);
        $res->assertJsonPath('summary.pending', 1);
        $res->assertJsonPath('summary.cancelled', 1);
        $res->assertJsonPath('summary.no_show', 1);
        $res->assertJsonPath('meta.total', 6);
        $this->assertCount(2, $res->json('data'));

        // Export returns all 6 rows (not just 2 from pagination)
        $exportRes = $this->getJson('/api/reports/reservations/export?date_from=2026-12-01&date_to=2026-12-20')
            ->assertOk();
        $exportRes->assertJsonPath('category', 'reservations');
        $exportRes->assertJsonPath('export_meta.total_matching', 6);
        $exportRes->assertJsonPath('export_meta.exported_count', 6);
        $exportRes->assertJsonPath('export_meta.truncated', false);
        $this->assertCount(6, $exportRes->json('data'));
    }

    public function test_revenue_report_calculates_exact_centavos_excludes_voids_and_subtracts_refunds(): void
    {
        $admin = $this->createUserWithRole(UserRole::ADMIN);
        Sanctum::actingAs($admin);

        $guest = Guest::query()->create([
            'first_name' => 'Marco',
            'last_name' => 'Tan',
            'phone' => '+63 917 333 4444',
        ]);

        // Active reservation billed 5000.00
        $res1 = Reservation::query()->create([
            'reservation_code' => 'RSV-REV-001',
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-10',
            'check_out_date' => '2026-12-12',
            'guests_count' => 2,
            'status' => ReservationStatus::CONFIRMED,
            'payment_status' => PaymentStatus::PARTIAL,
            'preferred_payment_method' => PaymentMethod::CARD,
            'total_amount' => 5000.00,
            'created_by' => $admin->id,
        ]);

        // Cancelled reservation (excluded from total_billed and outstanding_balance)
        Reservation::query()->create([
            'reservation_code' => 'RSV-REV-CXL',
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-12',
            'check_out_date' => '2026-12-14',
            'guests_count' => 1,
            'status' => ReservationStatus::CANCELLED,
            'payment_status' => PaymentStatus::UNPAID,
            'preferred_payment_method' => PaymentMethod::CASH,
            'total_amount' => 8000.00,
            'created_by' => $admin->id,
        ]);

        // Payment 1 (Card): 3000.35 completed on Dec 15 00:30 Manila (tests Manila day boundary)
        Payment::query()->create([
            'payment_code' => 'PAY-REV-001',
            'reservation_id' => $res1->id,
            'guest_id' => $guest->id,
            'transaction_type' => PaymentTransactionType::PAYMENT,
            'method' => PaymentMethod::CARD,
            'amount' => 3000.35,
            'status' => PaymentRecordStatus::COMPLETED,
            'paid_at' => Carbon::create(2026, 12, 15, 0, 30, 0, 'Asia/Manila')->setTimezone(config('app.timezone')),
            'received_by' => $admin->id,
        ]);

        // Payment 2 (Cash): 1000.15 completed on Dec 16 Manila
        Payment::query()->create([
            'payment_code' => 'PAY-REV-002',
            'reservation_id' => $res1->id,
            'guest_id' => $guest->id,
            'transaction_type' => PaymentTransactionType::PAYMENT,
            'method' => PaymentMethod::CASH,
            'amount' => 1000.15,
            'status' => PaymentRecordStatus::COMPLETED,
            'paid_at' => Carbon::create(2026, 12, 16, 11, 0, 0, 'Asia/Manila')->setTimezone(config('app.timezone')),
            'received_by' => $admin->id,
        ]);

        // Refund (Card): 500.10 completed on Dec 17 Manila
        Payment::query()->create([
            'payment_code' => 'REF-REV-001',
            'reservation_id' => $res1->id,
            'guest_id' => $guest->id,
            'transaction_type' => PaymentTransactionType::REFUND,
            'method' => PaymentMethod::CARD,
            'amount' => 500.10,
            'status' => PaymentRecordStatus::COMPLETED,
            'paid_at' => Carbon::create(2026, 12, 17, 15, 0, 0, 'Asia/Manila')->setTimezone(config('app.timezone')),
            'received_by' => $admin->id,
        ]);

        // Voided Payment (Online): 2500.00 (excluded from net_collected and method breakdown)
        Payment::query()->create([
            'payment_code' => 'PAY-REV-VOID',
            'reservation_id' => $res1->id,
            'guest_id' => $guest->id,
            'transaction_type' => PaymentTransactionType::PAYMENT,
            'method' => PaymentMethod::ONLINE,
            'amount' => 2500.00,
            'status' => PaymentRecordStatus::VOIDED,
            'paid_at' => Carbon::create(2026, 12, 17, 16, 0, 0, 'Asia/Manila')->setTimezone(config('app.timezone')),
            'received_by' => $admin->id,
            'voided_at' => Carbon::create(2026, 12, 17, 16, 5, 0, 'Asia/Manila')->setTimezone(config('app.timezone')),
            'voided_by' => $admin->id,
            'void_reason' => 'Test void',
        ]);

        // Filter starting Dec 15 Manila -> must include PAY-REV-001 (00:30 Manila = Dec 14 16:30 UTC)
        $res = $this->getJson('/api/reports/revenue?date_from=2026-12-15&date_to=2026-12-20')
            ->assertOk();

        // Net collected: 3000.35 + 1000.15 - 500.10 = 3500.40
        $this->assertEquals(4000.50, $res->json('summary.total_collected'));
        $this->assertEquals(500.10, $res->json('summary.total_refunded'));
        $this->assertEquals(3500.40, $res->json('summary.net_collected'));

        // Card net: 3000.35 - 500.10 = 2500.25; Cash: 1000.15; Online: 0.0
        $breakdown = collect($res->json('breakdown'))->keyBy('key');
        $this->assertEquals(2500.25, $breakdown['card']['amount']);
        $this->assertEquals(1000.15, $breakdown['cash']['amount']);
        $this->assertEquals(0.0, $breakdown['online']['amount']);

        // Wide range including res1 check_in_date (Dec 10): total_billed=5000.00, outstanding=5000.00-3500.40=1499.60
        $wideRes = $this->getJson('/api/reports/revenue?date_from=2026-12-01&date_to=2026-12-20')
            ->assertOk();
        $this->assertEquals(5000.00, $wideRes->json('summary.total_billed'));
        $this->assertEquals(1499.60, $wideRes->json('summary.outstanding_balance'));
    }

    public function test_occupancy_report_excludes_inactive_rooms_from_denominator_and_enriches_checked_in_stays(): void
    {
        $admin = $this->createUserWithRole(UserRole::ADMIN);
        Sanctum::actingAs($admin);

        $roomType = RoomType::query()->create([
            'name' => 'Suite',
            'base_price' => 5500.00,
            'max_occupancy' => 4,
            'bed_type' => '2 Queen Beds',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $occupiedRoom = Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '201', 'floor' => 2, 'status' => RoomStatus::OCCUPIED]);
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '202', 'floor' => 2, 'status' => RoomStatus::AVAILABLE]);
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '203', 'floor' => 2, 'status' => RoomStatus::CLEANING]);
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '204', 'floor' => 2, 'status' => RoomStatus::MAINTENANCE]);
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '205', 'floor' => 2, 'status' => RoomStatus::INACTIVE]);

        $guest = Guest::query()->create([
            'first_name' => 'Ana',
            'last_name' => 'Lim',
            'phone' => '+63 918 555 6666',
        ]);

        $stay = Reservation::query()->create([
            'reservation_code' => 'RSV-OCC-001',
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-18',
            'check_out_date' => '2026-12-22',
            'guests_count' => 2,
            'status' => ReservationStatus::CHECKED_IN,
            'payment_status' => PaymentStatus::PAID,
            'preferred_payment_method' => PaymentMethod::CARD,
            'total_amount' => 22000.00,
            'created_by' => $admin->id,
        ]);

        ReservationRoom::query()->create([
            'reservation_id' => $stay->id,
            'room_type_id' => $roomType->id,
            'room_id' => $occupiedRoom->id,
            'rate_per_night' => 5500.00,
            'subtotal' => 22000.00,
            'status' => ReservationRoomStatus::CHECKED_IN,
            'checked_in_at' => now(),
            'checked_in_by' => $admin->id,
        ]);

        $res = $this->getJson('/api/reports/occupancy?date_from=2026-12-18&date_to=2026-12-20')
            ->assertOk();

        // 1 occupied / 4 operational rooms (inactive excluded) = 25.0%
        $this->assertEquals(25.0, $res->json('summary.occupancy_rate'));
        $res->assertJsonPath('summary.occupied', 1);
        $res->assertJsonPath('summary.available', 1);
        $res->assertJsonPath('summary.cleaning', 1);
        $res->assertJsonPath('summary.maintenance', 1);
        $res->assertJsonPath('summary.inactive', 1);
        $res->assertJsonPath('summary.operational_total', 4);

        $rows = collect($res->json('data'))->keyBy('room_number');
        $this->assertSame('RSV-OCC-001', $rows['201']['current_reservation']['reservation_code']);
        $this->assertSame('Ana Lim', $rows['201']['current_reservation']['guest_name']);
        $this->assertNull($rows['202']['current_reservation']);
    }

    public function test_guests_report_classifies_returning_new_and_regular_guests(): void
    {
        $admin = $this->createUserWithRole(UserRole::ADMIN);
        Sanctum::actingAs($admin);

        // 1. Returning guest (created earlier, 2 non-cancelled stays, one overlapping period)
        Carbon::setTestNow(Carbon::create(2026, 10, 1, 10, 0, 0, 'Asia/Manila'));
        $returningGuest = Guest::query()->create([
            'first_name' => 'Carlos',
            'last_name' => 'Mendoza',
            'email' => 'carlos@example.com',
            'phone' => '+63 917 100 0001',
        ]);
        $regularGuest = Guest::query()->create([
            'first_name' => 'Bea',
            'last_name' => 'Alonzo',
            'email' => 'bea@example.com',
            'phone' => '+63 917 100 0002',
        ]);

        // 2. New guest created inside period (Dec 15)
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Manila'));
        Guest::query()->create([
            'first_name' => 'Sofia',
            'last_name' => 'Diaz',
            'email' => 'sofia@example.com',
            'phone' => '+63 917 100 0003',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 20, 14, 0, 0, 'Asia/Manila'));

        // Two stays for returning guest (Oct + Dec)
        Reservation::query()->create([
            'reservation_code' => 'RSV-G-001',
            'primary_guest_id' => $returningGuest->id,
            'check_in_date' => '2026-10-05',
            'check_out_date' => '2026-10-07',
            'guests_count' => 1,
            'status' => ReservationStatus::CHECKED_OUT,
            'payment_status' => PaymentStatus::PAID,
            'preferred_payment_method' => PaymentMethod::CARD,
            'total_amount' => 3000.00,
            'created_by' => $admin->id,
        ]);
        Reservation::query()->create([
            'reservation_code' => 'RSV-G-002',
            'primary_guest_id' => $returningGuest->id,
            'check_in_date' => '2026-12-16',
            'check_out_date' => '2026-12-18',
            'guests_count' => 1,
            'status' => ReservationStatus::CONFIRMED,
            'payment_status' => PaymentStatus::UNPAID,
            'preferred_payment_method' => PaymentMethod::CARD,
            'total_amount' => 3000.00,
            'created_by' => $admin->id,
        ]);

        // One stay in period for regular guest
        Reservation::query()->create([
            'reservation_code' => 'RSV-G-003',
            'primary_guest_id' => $regularGuest->id,
            'check_in_date' => '2026-12-17',
            'check_out_date' => '2026-12-19',
            'guests_count' => 1,
            'status' => ReservationStatus::CONFIRMED,
            'payment_status' => PaymentStatus::UNPAID,
            'preferred_payment_method' => PaymentMethod::CASH,
            'total_amount' => 3000.00,
            'created_by' => $admin->id,
        ]);

        $res = $this->getJson('/api/reports/guests?date_from=2026-12-01&date_to=2026-12-20')
            ->assertOk();

        $res->assertJsonPath('summary.total_guests', 3);
        $res->assertJsonPath('summary.new_guests', 1);
        $res->assertJsonPath('summary.returning_guests', 1);

        $rows = collect($res->json('data'))->keyBy('email');
        $this->assertSame('returning', $rows['carlos@example.com']['classification']);
        $this->assertSame('2026-10-05', $rows['carlos@example.com']['last_stay_date']);
        $this->assertSame('new', $rows['sofia@example.com']['classification']);
        $this->assertSame('regular', $rows['bea@example.com']['classification']);
    }

    public function test_report_validation_rejects_invalid_date_ranges_and_unsupported_export_categories(): void
    {
        Sanctum::actingAs($this->createUserWithRole(UserRole::ADMIN));

        // date_to before date_from
        $this->getJson('/api/reports/reservations?date_from=2026-12-20&date_to=2026-12-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to']);

        // Export exceeding 366 days
        $this->getJson('/api/reports/revenue/export?date_from=2025-01-01&date_to=2026-12-20')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to']);

        // Unsupported export category
        $this->getJson('/api/reports/housekeeping/export?date_from=2026-12-01&date_to=2026-12-20')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category']);
    }

    public function test_revenue_report_search_filters_total_billed_and_outstanding_balance_consistently(): void
    {
        $admin = $this->createUserWithRole(UserRole::ADMIN);
        Sanctum::actingAs($admin);

        $guestAlicia = Guest::query()->create([
            'first_name' => 'Alicia',
            'last_name' => 'Gomez',
            'phone' => '+63 917 500 0001',
        ]);

        $guestBenito = Guest::query()->create([
            'first_name' => 'Benito',
            'last_name' => 'Cruz',
            'phone' => '+63 917 500 0002',
        ]);

        // Reservation A: billed 5000.00, 2 payments totaling 3000.00 -> outstanding 2000.00
        $resA = Reservation::query()->create([
            'reservation_code' => 'RSV-SRCH-001',
            'primary_guest_id' => $guestAlicia->id,
            'check_in_date' => '2026-12-10',
            'check_out_date' => '2026-12-12',
            'guests_count' => 2,
            'status' => ReservationStatus::CONFIRMED,
            'payment_status' => PaymentStatus::PARTIAL,
            'preferred_payment_method' => PaymentMethod::CARD,
            'total_amount' => 5000.00,
            'created_by' => $admin->id,
        ]);

        // Reservation B: billed 8000.00, paid 4500.00 - refund 500.00 = 4000.00 -> outstanding 4000.00
        $resB = Reservation::query()->create([
            'reservation_code' => 'RSV-SRCH-002',
            'primary_guest_id' => $guestBenito->id,
            'check_in_date' => '2026-12-12',
            'check_out_date' => '2026-12-15',
            'guests_count' => 2,
            'status' => ReservationStatus::CHECKED_IN,
            'payment_status' => PaymentStatus::PARTIAL,
            'preferred_payment_method' => PaymentMethod::ONLINE,
            'total_amount' => 8000.00,
            'created_by' => $admin->id,
        ]);

        // Reservation Unpaid: billed 3000.00, 0 payments -> included only when unfiltered
        Reservation::query()->create([
            'reservation_code' => 'RSV-SRCH-UNPAID',
            'primary_guest_id' => $guestAlicia->id,
            'check_in_date' => '2026-12-15',
            'check_out_date' => '2026-12-16',
            'guests_count' => 1,
            'status' => ReservationStatus::CONFIRMED,
            'payment_status' => PaymentStatus::UNPAID,
            'preferred_payment_method' => PaymentMethod::CASH,
            'total_amount' => 3000.00,
            'created_by' => $admin->id,
        ]);

        // Cancelled reservation: excluded from total_billed & outstanding even if a payment matches search
        $resCancelled = Reservation::query()->create([
            'reservation_code' => 'RSV-SRCH-CXL',
            'primary_guest_id' => $guestBenito->id,
            'check_in_date' => '2026-12-14',
            'check_out_date' => '2026-12-16',
            'guests_count' => 1,
            'status' => ReservationStatus::CANCELLED,
            'payment_status' => PaymentStatus::UNPAID,
            'preferred_payment_method' => PaymentMethod::CASH,
            'total_amount' => 9000.00,
            'created_by' => $admin->id,
        ]);

        $paidAt = static fn (int $day, int $hour): Carbon => Carbon::create(2026, 12, $day, $hour, 0, 0, 'Asia/Manila')
            ->setTimezone(config('app.timezone'));

        Payment::query()->create([
            'payment_code' => 'PAY-SRCH-A1',
            'reservation_id' => $resA->id,
            'guest_id' => $guestAlicia->id,
            'transaction_type' => PaymentTransactionType::PAYMENT,
            'method' => PaymentMethod::CARD,
            'amount' => 2000.00,
            'status' => PaymentRecordStatus::COMPLETED,
            'paid_at' => $paidAt(10, 10),
            'received_by' => $admin->id,
        ]);

        Payment::query()->create([
            'payment_code' => 'PAY-SRCH-A2',
            'reservation_id' => $resA->id,
            'guest_id' => $guestAlicia->id,
            'transaction_type' => PaymentTransactionType::PAYMENT,
            'method' => PaymentMethod::CASH,
            'amount' => 1000.00,
            'status' => PaymentRecordStatus::COMPLETED,
            'paid_at' => $paidAt(11, 14),
            'received_by' => $admin->id,
        ]);

        Payment::query()->create([
            'payment_code' => 'PAY-SRCH-B1',
            'reservation_id' => $resB->id,
            'guest_id' => $guestBenito->id,
            'transaction_type' => PaymentTransactionType::PAYMENT,
            'method' => PaymentMethod::ONLINE,
            'reference_number' => 'GCASH-9988',
            'amount' => 4500.00,
            'status' => PaymentRecordStatus::COMPLETED,
            'paid_at' => $paidAt(12, 11),
            'received_by' => $admin->id,
        ]);

        Payment::query()->create([
            'payment_code' => 'REF-SRCH-B1',
            'reservation_id' => $resB->id,
            'guest_id' => $guestBenito->id,
            'transaction_type' => PaymentTransactionType::REFUND,
            'method' => PaymentMethod::ONLINE,
            'amount' => 500.00,
            'status' => PaymentRecordStatus::COMPLETED,
            'paid_at' => $paidAt(13, 15),
            'received_by' => $admin->id,
        ]);

        Payment::query()->create([
            'payment_code' => 'PAY-SRCH-CXL',
            'reservation_id' => $resCancelled->id,
            'guest_id' => $guestBenito->id,
            'transaction_type' => PaymentTransactionType::PAYMENT,
            'method' => PaymentMethod::CASH,
            'amount' => 9000.00,
            'status' => PaymentRecordStatus::VOIDED,
            'paid_at' => $paidAt(14, 12),
            'received_by' => $admin->id,
            'voided_at' => $paidAt(14, 13),
            'voided_by' => $admin->id,
            'void_reason' => 'Cancelled booking',
        ]);

        // 1. Unfiltered period summary preserves full period billed/outstanding (including unpaid reservation)
        $unfiltered = $this->getJson('/api/reports/revenue?date_from=2026-12-01&date_to=2026-12-20')
            ->assertOk();
        $this->assertEquals(16000.00, $unfiltered->json('summary.total_billed'));
        $this->assertEquals(9000.00, $unfiltered->json('summary.outstanding_balance'));
        $this->assertEquals(7500.00, $unfiltered->json('summary.total_collected'));
        $this->assertEquals(500.00, $unfiltered->json('summary.total_refunded'));
        $this->assertEquals(7000.00, $unfiltered->json('summary.net_collected'));
        $unfiltered->assertJsonPath('summary.transactions_count', 5);

        // 2. Search matching multiple payments on Reservation A must not double-count billed/outstanding
        $searchAlicia = $this->getJson('/api/reports/revenue?date_from=2026-12-01&date_to=2026-12-20&search=Alicia')
            ->assertOk();
        $this->assertEquals(5000.00, $searchAlicia->json('summary.total_billed'));
        $this->assertEquals(2000.00, $searchAlicia->json('summary.outstanding_balance'));
        $this->assertEquals(3000.00, $searchAlicia->json('summary.total_collected'));
        $this->assertEquals(3000.00, $searchAlicia->json('summary.net_collected'));
        $searchAlicia->assertJsonPath('summary.transactions_count', 2);

        // 3. Search by payment reference_number scopes billed/outstanding strictly to Reservation B
        $searchRef = $this->getJson('/api/reports/revenue?date_from=2026-12-01&date_to=2026-12-20&search=GCASH-9988')
            ->assertOk();
        $this->assertEquals(8000.00, $searchRef->json('summary.total_billed'));
        $this->assertEquals(4000.00, $searchRef->json('summary.outstanding_balance'));
        $this->assertEquals(4500.00, $searchRef->json('summary.total_collected'));
        $this->assertEquals(0.0, $searchRef->json('summary.total_refunded'));
        $this->assertEquals(4500.00, $searchRef->json('summary.net_collected'));
        $searchRef->assertJsonPath('summary.transactions_count', 1);

        // 4. Search matching only a cancelled reservation's payment keeps billed/outstanding at zero
        $searchCancelled = $this->getJson('/api/reports/revenue?date_from=2026-12-01&date_to=2026-12-20&search=PAY-SRCH-CXL')
            ->assertOk();
        $this->assertEquals(0.0, $searchCancelled->json('summary.total_billed'));
        $this->assertEquals(0.0, $searchCancelled->json('summary.outstanding_balance'));
        $this->assertEquals(0.0, $searchCancelled->json('summary.net_collected'));
        $searchCancelled->assertJsonPath('summary.transactions_count', 1);

        // 5. Empty search results return zero across all summary metrics
        $emptySearch = $this->getJson('/api/reports/revenue?date_from=2026-12-01&date_to=2026-12-20&search=NO-SUCH-MATCH')
            ->assertOk();
        $this->assertEquals(0.0, $emptySearch->json('summary.total_billed'));
        $this->assertEquals(0.0, $emptySearch->json('summary.outstanding_balance'));
        $this->assertEquals(0.0, $emptySearch->json('summary.total_collected'));
        $this->assertEquals(0.0, $emptySearch->json('summary.total_refunded'));
        $this->assertEquals(0.0, $emptySearch->json('summary.net_collected'));
        $emptySearch->assertJsonPath('summary.transactions_count', 0);
        $emptySearch->assertJsonPath('meta.total', 0);

        // 6. Export endpoint reflects the exact same search-filtered summary
        $exportAlicia = $this->getJson('/api/reports/revenue/export?date_from=2026-12-01&date_to=2026-12-20&search=Alicia')
            ->assertOk();
        $this->assertEquals(5000.00, $exportAlicia->json('summary.total_billed'));
        $this->assertEquals(2000.00, $exportAlicia->json('summary.outstanding_balance'));
        $exportAlicia->assertJsonPath('export_meta.total_matching', 2);
    }

    public function test_report_export_is_rate_limited_and_records_audit_log(): void
    {
        $manager = $this->createUserWithRole(UserRole::MANAGER);
        Sanctum::actingAs($manager);

        $firstExport = $this->getJson('/api/reports/reservations/export?date_from=2026-12-01&date_to=2026-12-20')
            ->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => User::class,
            'subject_id' => $manager->id,
            'event' => 'report.exported',
            'causer_id' => $manager->id,
        ]);

        $exportLog = ActivityLog::query()
            ->where('event', 'report.exported')
            ->where('causer_id', $manager->id)
            ->firstOrFail();

        $this->assertSame('reservations', $exportLog->properties['category']);
        $this->assertSame('2026-12-01', $exportLog->properties['date_from']);
        $this->assertSame('2026-12-20', $exportLog->properties['date_to']);
        $this->assertSame($firstExport->json('export_meta.exported_count'), $exportLog->properties['exported_count']);

        // Remaining 9 exports within the 10/min per-user quota succeed; 11th returns 429
        for ($i = 2; $i <= 10; $i++) {
            $this->getJson('/api/reports/reservations/export?date_from=2026-12-01&date_to=2026-12-20')
                ->assertOk();
        }

        $this->getJson('/api/reports/reservations/export?date_from=2026-12-01&date_to=2026-12-20')
            ->assertTooManyRequests();

        // Another authorized user has an independent export bucket
        $admin = $this->createUserWithRole(UserRole::ADMIN);
        Sanctum::actingAs($admin);

        $this->getJson('/api/reports/reservations/export?date_from=2026-12-01&date_to=2026-12-20')
            ->assertOk();
    }

    public function test_pdf_export_generates_valid_pdf_for_all_categories_and_handles_empty_and_multipage_data(): void
    {
        $manager = $this->createUserWithRole(UserRole::MANAGER);
        $guest = Guest::query()->create([
            'first_name' => 'Elena',
            'last_name' => 'Reyes',
            'email' => 'elena.pdf@example.com',
            'phone' => '+63 917 555 0101',
        ]);

        $roomType = RoomType::query()->create([
            'name' => 'Executive Suite',
            'base_price' => 8200.00,
            'max_occupancy' => 3,
            'bed_type' => '1 King Bed + Sofa Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $room = Room::query()->create([
            'room_type_id' => $roomType->id,
            'room_number' => '301',
            'floor' => 3,
            'status' => RoomStatus::OCCUPIED,
        ]);

        // Create 35 reservations so PDF spans multiple pages cleanly
        $primaryReservation = null;
        for ($i = 1; $i <= 35; $i++) {
            $res = Reservation::query()->create([
                'reservation_code' => sprintf('RSV-PDF-%03d', $i),
                'primary_guest_id' => $guest->id,
                'check_in_date' => '2026-12-10',
                'check_out_date' => '2026-12-12',
                'guests_count' => 2,
                'status' => $i === 1 ? ReservationStatus::CHECKED_IN : ReservationStatus::CONFIRMED,
                'payment_status' => PaymentStatus::PAID,
                'preferred_payment_method' => PaymentMethod::CARD,
                'total_amount' => 8200.00,
                'created_by' => $manager->id,
            ]);

            ReservationRoom::query()->create([
                'reservation_id' => $res->id,
                'room_type_id' => $roomType->id,
                'room_id' => $i === 1 ? $room->id : null,
                'rate_per_night' => 4100.00,
                'subtotal' => 8200.00,
                'status' => $i === 1 ? ReservationRoomStatus::CHECKED_IN : ReservationRoomStatus::RESERVED,
                'checked_in_at' => $i === 1 ? now() : null,
            ]);

            if ($i === 1) {
                $primaryReservation = $res;
            }
        }

        Payment::query()->create([
            'payment_code' => 'PAY-PDF-001',
            'reservation_id' => $primaryReservation->id,
            'guest_id' => $guest->id,
            'transaction_type' => PaymentTransactionType::PAYMENT,
            'amount' => 8200.00,
            'method' => PaymentMethod::CARD,
            'status' => PaymentRecordStatus::COMPLETED,
            'paid_at' => now(),
            'received_by' => $manager->id,
        ]);

        Payment::query()->create([
            'payment_code' => 'PAY-PDF-002',
            'reservation_id' => $primaryReservation->id,
            'guest_id' => $guest->id,
            'transaction_type' => PaymentTransactionType::REFUND,
            'amount' => 1200.00,
            'method' => PaymentMethod::CARD,
            'status' => PaymentRecordStatus::COMPLETED,
            'paid_at' => now(),
            'received_by' => $manager->id,
        ]);

        // Unauthenticated and Front Desk remain denied on PDF export
        $this->get('/api/reports/reservations/export?format=pdf')->assertUnauthorized();
        Sanctum::actingAs($this->createUserWithRole(UserRole::FRONT_DESK));
        $this->get('/api/reports/reservations/export?format=pdf')->assertForbidden();

        Sanctum::actingAs($manager);

        // Invalid format rejected (422)
        $this->getJson('/api/reports/reservations/export?format=xml')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['format']);

        // All 4 categories return genuine PDF documents with proper headers and audit logs
        foreach (['reservations', 'revenue', 'occupancy', 'guests'] as $category) {
            $res = $this->get("/api/reports/{$category}/export?format=pdf&date_from=2026-12-01&date_to=2026-12-20");

            $res->assertOk();
            $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
            $this->assertStringContainsString(
                "resotel-{$category}-report-2026-12-01-to-2026-12-20.pdf",
                (string) $res->headers->get('Content-Disposition')
            );
            $this->assertSame('false', $res->headers->get('X-Report-Truncated'));

            $binary = (string) $res->getContent();
            $this->assertStringStartsWith('%PDF-', $binary);
            $this->assertGreaterThan(1000, strlen($binary));

            if ($category === 'reservations') {
                // 35 reservation rows in A4 landscape must span multiple PDF pages
                $pageCount = preg_match_all('/\/Type\s*\/Page\b/', $binary);
                $this->assertGreaterThan(1, $pageCount, 'Expected multi-page PDF for 35 reservation rows.');
            }
        }

        // Empty dataset period still produces a valid PDF cleanly
        $emptyRes = $this->get('/api/reports/reservations/export?format=pdf&date_from=2025-01-01&date_to=2025-01-05');
        $emptyRes->assertOk();
        $this->assertSame('application/pdf', $emptyRes->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', (string) $emptyRes->getContent());

        // Verify audit log records PDF format
        $pdfLog = ActivityLog::query()
            ->where('event', 'report.exported')
            ->where('causer_id', $manager->id)
            ->orderByDesc('id')
            ->firstOrFail();

        $this->assertSame('pdf', $pdfLog->properties['format']);
    }
}
