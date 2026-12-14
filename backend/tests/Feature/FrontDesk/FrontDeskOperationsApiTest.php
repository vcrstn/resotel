<?php

namespace Tests\Feature\FrontDesk;

use App\Enums\HousekeepingPriority;
use App\Enums\HousekeepingTaskStatus;
use App\Enums\HousekeepingTaskType;
use App\Enums\MaintenanceCategory;
use App\Enums\MaintenanceLocationType;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceRequestStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReservationRoomStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Requests\Reservations\CancelReservationRequest;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\HousekeepingTask;
use App\Models\MaintenanceRequest;
use App\Models\Permission;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Models\RoomType;
use App\Models\User;
use App\Services\FrontDeskService;
use App\Services\PaymentService;
use App\Services\RoomAvailabilityService;
use App\Services\RoomStatusService;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class FrontDeskOperationsApiTest extends TestCase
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

    /**
     * @return array{deluxe: RoomType, suite: RoomType, r101: Room, r102: Room, r201: Room, guest: Guest}
     */
    private function seedHotelFixture(): array
    {
        $deluxe = RoomType::query()->create([
            'name' => 'Deluxe '.uniqid(),
            'base_price' => 3500.00,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $suite = RoomType::query()->create([
            'name' => 'Suite '.uniqid(),
            'base_price' => 6000.00,
            'max_occupancy' => 3,
            'bed_type' => '1 King Bed + Sofa',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $r101 = Room::query()->create([
            'room_type_id' => $deluxe->id,
            'room_number' => '101',
            'floor' => 1,
            'status' => RoomStatus::AVAILABLE,
        ]);

        $r102 = Room::query()->create([
            'room_type_id' => $deluxe->id,
            'room_number' => '102',
            'floor' => 1,
            'status' => RoomStatus::AVAILABLE,
        ]);

        $r201 = Room::query()->create([
            'room_type_id' => $suite->id,
            'room_number' => '201',
            'floor' => 2,
            'status' => RoomStatus::AVAILABLE,
        ]);

        $guest = Guest::query()->create([
            'first_name' => 'Elena',
            'last_name' => 'Reyes',
            'email' => 'elena.'.uniqid().'@example.com',
            'phone' => '+63 917 555 0001',
        ]);

        return compact('deluxe', 'suite', 'r101', 'r102', 'r201', 'guest');
    }

    /**
     * @param  list<array{room_type: RoomType, room_id?: int|null}>  $lines
     * @return array{reservation: Reservation, reservation_rooms: list<ReservationRoom>}
     */
    private function createReservationWithLines(
        Guest $guest,
        array $lines,
        string $checkInDate = '2026-12-20',
        string $checkOutDate = '2026-12-22',
        ReservationStatus $status = ReservationStatus::CONFIRMED,
    ): array {
        $nights = (int) Carbon::parse($checkInDate)->diffInDays(Carbon::parse($checkOutDate));
        $total = 0.0;
        foreach ($lines as $line) {
            $total = round($total + ((float) $line['room_type']->base_price * $nights), 2);
        }

        $reservation = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-'.random_int(1000, 9999),
            'primary_guest_id' => $guest->id,
            'check_in_date' => $checkInDate,
            'check_out_date' => $checkOutDate,
            'guests_count' => 2,
            'status' => $status,
            'payment_status' => PaymentStatus::UNPAID,
            'total_amount' => $total,
        ]);

        $createdLines = [];
        foreach ($lines as $line) {
            $rate = (float) $line['room_type']->base_price;
            $createdLines[] = ReservationRoom::query()->create([
                'reservation_id' => $reservation->id,
                'room_type_id' => $line['room_type']->id,
                'room_id' => $line['room_id'] ?? null,
                'rate_per_night' => $rate,
                'subtotal' => round($rate * $nights, 2),
                'status' => ReservationRoomStatus::RESERVED,
            ]);
        }

        return [
            'reservation' => $reservation,
            'reservation_rooms' => $createdLines,
        ];
    }

    public function test_unauthenticated_and_unauthorized_requests_are_rejected_on_front_desk_endpoints(): void
    {
        $fx = $this->seedHotelFixture();
        $booking = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r101']->id],
        ]);
        $reservation = $booking['reservation'];

        $this->getJson('/api/front-desk/arrivals')->assertUnauthorized();
        $this->getJson('/api/front-desk/in-house')->assertUnauthorized();
        $this->getJson('/api/front-desk/departures')->assertUnauthorized();
        $this->postJson("/api/reservations/{$reservation->id}/assign-rooms", [])->assertUnauthorized();
        $this->postJson("/api/reservations/{$reservation->id}/check-in", [])->assertUnauthorized();
        $this->postJson("/api/reservations/{$reservation->id}/check-out", [])->assertUnauthorized();

        // Dynamically revoke front_desk.check_in and front_desk.check_out from front_desk role
        $frontDesk = User::factory()->create();
        $fdRole = Role::query()->where('slug', UserRole::FRONT_DESK->value)->firstOrFail();
        $checkInPerm = Permission::query()->where('name', 'front_desk.check_in')->firstOrFail();
        $checkOutPerm = Permission::query()->where('name', 'front_desk.check_out')->firstOrFail();
        $fdRole->permissions()->detach([$checkInPerm->id, $checkOutPerm->id]);
        $frontDesk->flushPermissionCache();

        Sanctum::actingAs($frontDesk);

        $this->getJson('/api/front-desk/arrivals')->assertOk();
        $this->postJson("/api/reservations/{$reservation->id}/assign-rooms", [
            'assignments' => [
                ['reservation_room_id' => $booking['reservation_rooms'][0]->id, 'room_id' => $fx['r101']->id],
            ],
        ])->assertForbidden();
        $this->postJson("/api/reservations/{$reservation->id}/check-in", [])->assertForbidden();
        $this->postJson("/api/reservations/{$reservation->id}/check-out", [])->assertForbidden();
    }

    public function test_front_desk_arrivals_in_house_and_departures_queues_filter_accurately(): void
    {
        $frontDesk = User::factory()->create();
        $fx = $this->seedHotelFixture();

        // Arriving today (2026-12-20)
        $arrivalToday = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r101']->id],
        ], '2026-12-20', '2026-12-22');

        // Arriving tomorrow (2026-12-21)
        $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe']],
        ], '2026-12-21', '2026-12-23');

        // Checked-in guest departing today (2026-12-20)
        $departingToday = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['suite'], 'room_id' => $fx['r201']->id],
        ], '2026-12-18', '2026-12-20', ReservationStatus::CHECKED_IN);
        $departingToday['reservation_rooms'][0]->update([
            'status' => ReservationRoomStatus::CHECKED_IN,
            'checked_in_at' => now()->subDays(2),
            'checked_in_by' => $frontDesk->id,
        ]);
        $fx['r201']->update(['status' => RoomStatus::OCCUPIED]);

        Sanctum::actingAs($frontDesk);

        // Arrivals today (defaults to Asia/Manila today 2026-12-20)
        $this->getJson('/api/front-desk/arrivals')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $arrivalToday['reservation']->id);

        // Arrivals for tomorrow via explicit ?date=
        $this->getJson('/api/front-desk/arrivals?date=2026-12-21')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // In-house shows currently checked_in stays
        $this->getJson('/api/front-desk/in-house')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $departingToday['reservation']->id);

        // Departures today shows departing stay
        $this->getJson('/api/front-desk/departures?search=201')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $departingToday['reservation']->id);
    }

    public function test_room_assignment_validates_type_availability_readiness_overlaps_and_reassignment(): void
    {
        $frontDesk = User::factory()->create();
        $fx = $this->seedHotelFixture();

        // Multi-room reservation: 2 deluxe rooms
        $booking = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe']],
            ['room_type' => $fx['deluxe']],
        ]);
        $reservation = $booking['reservation'];
        [$line1, $line2] = $booking['reservation_rooms'];

        Sanctum::actingAs($frontDesk);

        // Wrong room type (Suite 201 assigned to Deluxe line) -> 422
        $this->postJson("/api/reservations/{$reservation->id}/assign-rooms", [
            'assignments' => [
                ['reservation_room_id' => $line1->id, 'room_id' => $fx['r201']->id],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assignments.0.room_id']);

        // Duplicate physical room in same reservation -> 422
        $this->postJson("/api/reservations/{$reservation->id}/assign-rooms", [
            'assignments' => [
                ['reservation_room_id' => $line1->id, 'room_id' => $fx['r101']->id],
                ['reservation_room_id' => $line2->id, 'room_id' => $fx['r101']->id],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assignments.0.room_id', 'assignments.1.room_id']);

        // Non-available room statuses rejected (cleaning, maintenance, inactive, occupied)
        foreach ([RoomStatus::CLEANING, RoomStatus::MAINTENANCE, RoomStatus::INACTIVE, RoomStatus::OCCUPIED] as $badStatus) {
            $fx['r101']->update(['status' => $badStatus]);

            $this->postJson("/api/reservations/{$reservation->id}/assign-rooms", [
                'assignments' => [
                    ['reservation_room_id' => $line1->id, 'room_id' => $fx['r101']->id],
                ],
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['assignments.0.room_id']);
        }
        $fx['r101']->update(['status' => RoomStatus::AVAILABLE]);

        // Open housekeeping task blocks assignment even if status was available
        $hkTask = HousekeepingTask::query()->create([
            'task_code' => 'HK-900001',
            'room_id' => $fx['r101']->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::PENDING,
        ]);
        $this->postJson("/api/reservations/{$reservation->id}/assign-rooms", [
            'assignments' => [
                ['reservation_room_id' => $line1->id, 'room_id' => $fx['r101']->id],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assignments.0.room_id']);
        $hkTask->update(['status' => HousekeepingTaskStatus::CANCELLED]);

        // Open out-of-service maintenance blocks assignment
        $maint = MaintenanceRequest::query()->create([
            'request_code' => 'MNT-900001',
            'location_type' => MaintenanceLocationType::GUEST_ROOM,
            'room_id' => $fx['r101']->id,
            'description' => 'AC unit leaking water onto carpet.',
            'category' => MaintenanceCategory::AIR_CONDITIONING,
            'priority' => MaintenancePriority::HIGH,
            'status' => MaintenanceRequestStatus::PENDING,
            'room_out_of_service' => true,
        ]);
        $this->postJson("/api/reservations/{$reservation->id}/assign-rooms", [
            'assignments' => [
                ['reservation_room_id' => $line1->id, 'room_id' => $fx['r101']->id],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assignments.0.room_id']);
        $maint->update(['status' => MaintenanceRequestStatus::CANCELLED]);

        // Overlapping booking on r102 blocks assignment
        $overlapping = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r102']->id],
        ], '2026-12-21', '2026-12-23');

        $this->postJson("/api/reservations/{$reservation->id}/assign-rooms", [
            'assignments' => [
                ['reservation_room_id' => $line1->id, 'room_id' => $fx['r101']->id],
                ['reservation_room_id' => $line2->id, 'room_id' => $fx['r102']->id],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assignments.1.room_id']);

        // Cancel overlapping booking -> r102 is now free -> multi-room assignment succeeds
        $overlapping['reservation']->update(['status' => ReservationStatus::CANCELLED]);
        $overlapping['reservation_rooms'][0]->update(['status' => ReservationRoomStatus::CANCELLED]);

        $this->postJson("/api/reservations/{$reservation->id}/assign-rooms", [
            'assignments' => [
                ['reservation_room_id' => $line1->id, 'room_id' => $fx['r101']->id],
                ['reservation_room_id' => $line2->id, 'room_id' => $fx['r102']->id],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.reservation_rooms.0.room_id', $fx['r101']->id)
            ->assertJsonPath('data.reservation_rooms.1.room_id', $fx['r102']->id);

        // Reassignment before check-in is allowed (swap r101 <-> r102)
        $this->postJson("/api/reservations/{$reservation->id}/assign-rooms", [
            'assignments' => [
                ['reservation_room_id' => $line1->id, 'room_id' => $fx['r102']->id],
                ['reservation_room_id' => $line2->id, 'room_id' => $fx['r101']->id],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.reservation_rooms.0.room_id', $fx['r102']->id)
            ->assertJsonPath('data.reservation_rooms.1.room_id', $fx['r101']->id);

        // Check in, then verify reassignment is rejected after check-in
        $this->postJson("/api/reservations/{$reservation->id}/check-in", [])->assertOk();

        $this->postJson("/api/reservations/{$reservation->id}/assign-rooms", [
            'assignments' => [
                ['reservation_room_id' => $line1->id, 'room_id' => $fx['r101']->id],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reservation']);
    }

    public function test_check_in_enforces_confirmed_status_date_window_readiness_and_whole_reservation_atomicity(): void
    {
        $frontDesk = User::factory()->create();
        $fx = $this->seedHotelFixture();
        Sanctum::actingAs($frontDesk);

        // 1) Pending reservation cannot check in
        $pending = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r101']->id],
        ], '2026-12-20', '2026-12-22', ReservationStatus::PENDING);

        $this->postJson("/api/reservations/{$pending['reservation']->id}/check-in", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reservation']);

        // 2) Early check-in rejected (today in Asia/Manila is 2026-12-20, reservation starts 2026-12-21)
        $early = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r101']->id],
        ], '2026-12-21', '2026-12-23');

        $this->postJson("/api/reservations/{$early['reservation']->id}/check-in", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['check_in_date']);

        // 3) Expired check-in rejected (check_out_date == today 2026-12-20)
        $expired = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r101']->id],
        ], '2026-12-18', '2026-12-20');

        $this->postJson("/api/reservations/{$expired['reservation']->id}/check-in", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['check_in_date']);

        // Clean up conflicting helper bookings so r101 & r102 are free for 2026-12-20..2026-12-22
        foreach ([$pending, $early, $expired] as $b) {
            $b['reservation']->update(['status' => ReservationStatus::CANCELLED]);
            $b['reservation_rooms'][0]->update(['status' => ReservationRoomStatus::CANCELLED]);
        }

        // 4) Multi-room reservation: line1 assigned (r101), line2 unassigned -> atomic check-in fails cleanly
        $multi = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r101']->id],
            ['room_type' => $fx['deluxe'], 'room_id' => null],
        ]);
        $reservation = $multi['reservation'];
        [$line1, $line2] = $multi['reservation_rooms'];

        $this->postJson("/api/reservations/{$reservation->id}/check-in", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_assignments']);

        // Ensure zero partial mutation happened
        $this->assertSame(ReservationStatus::CONFIRMED, $reservation->fresh()->status);
        $this->assertSame(ReservationRoomStatus::RESERVED, $line1->fresh()->status);
        $this->assertSame(RoomStatus::AVAILABLE, $fx['r101']->fresh()->status);

        // 5) If room 102 is cleaning, whole-reservation inline check-in fails atomically
        $fx['r102']->update(['status' => RoomStatus::CLEANING]);
        $this->postJson("/api/reservations/{$reservation->id}/check-in", [
            'room_assignments' => [
                ['reservation_room_id' => $line2->id, 'room_id' => $fx['r102']->id],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_assignments']);

        $this->assertSame(ReservationStatus::CONFIRMED, $reservation->fresh()->status);
        $this->assertSame(RoomStatus::AVAILABLE, $fx['r101']->fresh()->status);

        // 6) Make r102 available -> inline assignment + whole-reservation check-in succeeds atomically
        $fx['r102']->update(['status' => RoomStatus::AVAILABLE]);

        $resp = $this->postJson("/api/reservations/{$reservation->id}/check-in", [
            'room_assignments' => [
                ['reservation_room_id' => $line2->id, 'room_id' => $fx['r102']->id],
            ],
        ]);

        $resp->assertOk()
            ->assertJsonPath('data.status', ReservationStatus::CHECKED_IN->value)
            ->assertJsonPath('data.reservation_rooms.0.status', ReservationRoomStatus::CHECKED_IN->value)
            ->assertJsonPath('data.reservation_rooms.0.checked_in_by', $frontDesk->id)
            ->assertJsonPath('data.reservation_rooms.1.status', ReservationRoomStatus::CHECKED_IN->value)
            ->assertJsonPath('data.reservation_rooms.1.room_id', $fx['r102']->id)
            ->assertJsonPath('data.reservation_rooms.1.checked_in_by', $frontDesk->id);

        $this->assertNotNull($line1->fresh()->checked_in_at);
        $this->assertNotNull($line2->fresh()->checked_in_at);
        $this->assertSame(RoomStatus::OCCUPIED, $fx['r101']->fresh()->status);
        $this->assertSame(RoomStatus::OCCUPIED, $fx['r102']->fresh()->status);

        // Room status logs & activity logs recorded
        $this->assertSame(2, RoomStatusLog::query()
            ->where('to_status', RoomStatus::OCCUPIED->value)
            ->where('source_type', ReservationRoom::class)
            ->where('changed_by', $frontDesk->id)
            ->count());

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => Reservation::class,
            'subject_id' => $reservation->id,
            'event' => 'checked_in',
            'causer_id' => $frontDesk->id,
        ]);

        // 7) Duplicate check-in rejected
        $this->postJson("/api/reservations/{$reservation->id}/check-in", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reservation']);
    }

    public function test_normal_checkout_moves_rooms_to_cleaning_creates_unassigned_tasks_and_blocks_duplicate_checkout(): void
    {
        $frontDesk = User::factory()->create();
        $fx = $this->seedHotelFixture();
        $booking = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r101']->id],
            ['room_type' => $fx['suite'], 'room_id' => $fx['r201']->id],
        ]);
        $reservation = $booking['reservation']; // 2 nights * (3500 + 6000) = 19,000.00

        Sanctum::actingAs($frontDesk);

        // Check in first
        $this->postJson("/api/reservations/{$reservation->id}/check-in", [])->assertOk();

        // Settle full balance via Payment API
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 19000,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        // Normal check-out succeeds for Front Desk
        $checkout = $this->postJson("/api/reservations/{$reservation->id}/check-out", []);

        $checkout->assertOk()
            ->assertJsonPath('unpaid_override', false)
            ->assertJsonPath('data.status', ReservationStatus::CHECKED_OUT->value)
            ->assertJsonPath('data.reservation_rooms.0.status', ReservationRoomStatus::CHECKED_OUT->value)
            ->assertJsonPath('data.reservation_rooms.0.checked_out_by', $frontDesk->id)
            ->assertJsonPath('data.reservation_rooms.1.status', ReservationRoomStatus::CHECKED_OUT->value)
            ->assertJsonPath('data.reservation_rooms.1.checked_out_by', $frontDesk->id)
            ->assertJsonCount(2, 'housekeeping_tasks')
            ->assertJsonPath('housekeeping_tasks.0.task_code', 'HK-000001')
            ->assertJsonPath('housekeeping_tasks.0.task_type', HousekeepingTaskType::CLEANING->value)
            ->assertJsonPath('housekeeping_tasks.0.status', HousekeepingTaskStatus::PENDING->value)
            ->assertJsonPath('housekeeping_tasks.0.assigned_staff_id', null)
            ->assertJsonPath('housekeeping_tasks.1.task_code', 'HK-000002')
            ->assertJsonPath('housekeeping_tasks.1.assigned_staff_id', null)
            ->assertJsonPath('summary.outstanding_balance', 0);

        $this->assertSame(RoomStatus::CLEANING, $fx['r101']->fresh()->status);
        $this->assertSame(RoomStatus::CLEANING, $fx['r201']->fresh()->status);
        $this->assertNotNull($booking['reservation_rooms'][0]->fresh()->checked_out_at);
        $this->assertNotNull($booking['reservation_rooms'][1]->fresh()->checked_out_at);

        // Verify RoomStatusLog (occupied -> cleaning) and ActivityLogs
        $this->assertSame(2, RoomStatusLog::query()
            ->where('from_status', RoomStatus::OCCUPIED->value)
            ->where('to_status', RoomStatus::CLEANING->value)
            ->where('source_type', ReservationRoom::class)
            ->where('changed_by', $frontDesk->id)
            ->count());

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => Reservation::class,
            'subject_id' => $reservation->id,
            'event' => 'checked_out',
            'causer_id' => $frontDesk->id,
        ]);

        // Duplicate checkout rejected
        $this->postJson("/api/reservations/{$reservation->id}/check-out", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reservation']);
    }

    public function test_unpaid_checkout_override_enforces_rbac_reason_and_audit_logging(): void
    {
        $frontDesk = User::factory()->create();
        $manager = User::factory()->manager()->create();
        $admin = User::factory()->admin()->create();
        $fx = $this->seedHotelFixture();

        // Two checked-in unpaid reservations (one for Manager override, one for Admin override)
        $b1 = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r101']->id],
        ]);
        $b2 = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r102']->id],
        ]);

        Sanctum::actingAs($frontDesk);
        $this->postJson("/api/reservations/{$b1['reservation']->id}/check-in", [])->assertOk();
        $this->postJson("/api/reservations/{$b2['reservation']->id}/check-in", [])->assertOk();

        // Record partial payment on b1 (3,000 out of 7,000 -> 4,000 outstanding)
        $this->postJson("/api/reservations/{$b1['reservation']->id}/payments", [
            'amount' => 3000,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        // 1) Normal unpaid checkout rejected with 422
        $this->postJson("/api/reservations/{$b1['reservation']->id}/check-out", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        // 2) Front Desk attempting unpaid override rejected with 403
        $this->postJson("/api/reservations/{$b1['reservation']->id}/check-out", [
            'allow_unpaid_override' => true,
            'override_reason' => 'Corporate account billing',
        ])->assertForbidden();

        // 3) Manager omitting override_reason -> 422
        Sanctum::actingAs($manager);
        $this->postJson("/api/reservations/{$b1['reservation']->id}/check-out", [
            'allow_unpaid_override' => true,
            'override_reason' => '   ',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['override_reason']);

        // 4) Manager with valid override_reason -> succeeds with complete audit trail
        $managerOut = $this->postJson("/api/reservations/{$b1['reservation']->id}/check-out", [
            'allow_unpaid_override' => true,
            'override_reason' => 'Approved corporate direct-bill invoice #CB-4401',
        ]);

        $managerOut->assertOk()
            ->assertJsonPath('unpaid_override', true)
            ->assertJsonPath('data.status', ReservationStatus::CHECKED_OUT->value)
            ->assertJsonPath('summary.total_amount', 7000)
            ->assertJsonPath('summary.net_paid', 3000)
            ->assertJsonPath('summary.outstanding_balance', 4000)
            ->assertJsonPath('summary.payment_status', PaymentStatus::PARTIAL->value)
            ->assertJsonCount(1, 'housekeeping_tasks');

        $overrideLog = ActivityLog::query()
            ->where('subject_type', Reservation::class)
            ->where('subject_id', $b1['reservation']->id)
            ->where('event', 'unpaid_checkout_override')
            ->firstOrFail();

        $this->assertSame($manager->id, $overrideLog->causer_id);
        $this->assertSame($manager->id, $overrideLog->properties['authorized_by']);
        $this->assertSame('Approved corporate direct-bill invoice #CB-4401', $overrideLog->properties['override_reason']);
        $this->assertEquals(4000, $overrideLog->properties['financial_state']['outstanding_balance']);
        $this->assertSame(PaymentStatus::PARTIAL->value, $overrideLog->properties['financial_state']['payment_status']);

        // 5) Admin can also authorize unpaid checkout override on b2
        Sanctum::actingAs($admin);
        $this->postJson("/api/reservations/{$b2['reservation']->id}/check-out", [
            'allow_unpaid_override' => true,
            'override_reason' => 'Executive VIP waiver approved by GM',
        ])
            ->assertOk()
            ->assertJsonPath('unpaid_override', true)
            ->assertJsonPath('summary.outstanding_balance', 7000)
            ->assertJsonPath('summary.payment_status', PaymentStatus::UNPAID->value);
    }

    public function test_housekeeping_task_code_collision_retries_safely_and_handles_exhaustion_and_unrelated_errors(): void
    {
        $manager = User::factory()->manager()->create();
        $fx = $this->seedHotelFixture();

        // Seed existing HK-000001 on r201 so attempt 1 collides on unique task_code
        HousekeepingTask::query()->create([
            'task_code' => 'HK-000001',
            'room_id' => $fx['r201']->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::COMPLETED,
            'started_at' => now()->subHours(2),
            'completed_at' => now()->subHour(),
            'verified_at' => now()->subMinutes(30),
        ]);

        $b1 = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r101']->id],
        ]);
        $b2 = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r102']->id],
        ]);

        $baseService = app(FrontDeskService::class);
        $baseService->checkIn($b1['reservation'], [], $manager);
        $baseService->checkIn($b2['reservation'], [], $manager);

        app(PaymentService::class)->recordPayment($b1['reservation'], [
            'amount' => 7000,
            'method' => PaymentMethod::CASH->value,
        ], $manager);
        app(PaymentService::class)->recordPayment($b2['reservation'], [
            'amount' => 7000,
            'method' => PaymentMethod::CASH->value,
        ], $manager);

        // 1) Subclass returns HK-000001 on first attempt -> recovers via savepoint retry to HK-000002
        $retryingService = new class(app(RoomAvailabilityService::class), app(RoomStatusService::class), app(PaymentService::class)) extends FrontDeskService
        {
            public int $attempts = 0;

            protected function generateNextTaskCode(int $minSequence = 0): string
            {
                $this->attempts++;
                if ($this->attempts === 1) {
                    return 'HK-000001';
                }

                return parent::generateNextTaskCode($minSequence);
            }
        };

        $result = $retryingService->checkOut($b1['reservation'], [], $manager);
        $this->assertSame(2, $retryingService->attempts);
        $this->assertSame('HK-000002', $result['housekeeping_tasks']->first()->task_code);
        $this->assertSame(ReservationStatus::CHECKED_OUT, $b1['reservation']->fresh()->status);

        // 2) Persistent collision exhausts retries -> throws controlled RuntimeException and rolls back checkout atomically
        $exhaustingService = new class(app(RoomAvailabilityService::class), app(RoomStatusService::class), app(PaymentService::class)) extends FrontDeskService
        {
            public int $attempts = 0;

            protected function generateNextTaskCode(int $minSequence = 0): string
            {
                $this->attempts++;

                return 'HK-000001';
            }
        };

        try {
            $exhaustingService->checkOut($b2['reservation'], [], $manager);
            $this->fail('Expected RuntimeException on task_code retry exhaustion was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Unable to generate a unique housekeeping task code', $e->getMessage());
            $this->assertSame(10, $exhaustingService->attempts);
            $this->assertInstanceOf(QueryException::class, $e->getPrevious());
        }

        // Verify checkout rolled back atomically on exhaustion
        $this->assertSame(ReservationStatus::CHECKED_IN, $b2['reservation']->fresh()->status);
        $this->assertSame(RoomStatus::OCCUPIED, $fx['r102']->fresh()->status);

        // 3) Unrelated QueryException (e.g., FK failure on invalid room_id) MUST NOT retry
        $unrelatedService = new class(app(RoomAvailabilityService::class), app(RoomStatusService::class), app(PaymentService::class)) extends FrontDeskService
        {
            public int $attempts = 0;

            protected function generateNextTaskCode(int $minSequence = 0): string
            {
                $this->attempts++;

                return parent::generateNextTaskCode($minSequence);
            }
        };

        HousekeepingTask::creating(static function (HousekeepingTask $task): void {
            $task->room_id = 999999;
        });

        try {
            $unrelatedService->checkOut($b2['reservation'], [], $manager);
            $this->fail('Expected QueryException for unrelated housekeeping FK error was not thrown.');
        } catch (QueryException) {
            $this->assertSame(1, $unrelatedService->attempts);
        } finally {
            HousekeepingTask::flushEventListeners();
        }
    }

    public function test_checked_in_reservation_update_and_cancellation_safeguards(): void
    {
        $frontDesk = User::factory()->create();
        $fx = $this->seedHotelFixture();
        $booking = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r101']->id],
        ]);
        $reservation = $booking['reservation'];

        // Capture a stale confirmed snapshot before check-in (to test cancel() lock & fresh validation)
        $staleConfirmedSnapshot = Reservation::query()->findOrFail($reservation->id);

        Sanctum::actingAs($frontDesk);
        $this->postJson("/api/reservations/{$reservation->id}/check-in", [])->assertOk();

        // 1) Downgrading status on a checked-in reservation via PATCH is rejected
        $this->patchJson("/api/reservations/{$reservation->id}", [
            'status' => ReservationStatus::CONFIRMED->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        // 2) Modifying check_in_date on a checked-in reservation is rejected
        $this->patchJson("/api/reservations/{$reservation->id}", [
            'check_in_date' => '2026-12-19',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['check_in_date']);

        // 3) Extending check_out_date and updating special_requests remain allowed on a checked-in reservation
        $this->patchJson("/api/reservations/{$reservation->id}", [
            'check_out_date' => '2026-12-23',
            'special_requests' => 'Extra pillows requested during stay',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', ReservationStatus::CHECKED_IN->value)
            ->assertJsonPath('data.check_out_date', '2026-12-23')
            ->assertJsonPath('data.total_amount', 10500)
            ->assertJsonPath('data.special_requests', 'Extra pillows requested during stay');

        // 4) Cancelling via API is rejected
        $this->postJson("/api/reservations/{$reservation->id}/cancel", [
            'cancellation_reason' => 'Too late',
        ])->assertUnprocessable();

        // 5) Even if ReservationController::cancel() is invoked with a stale pre-check-in snapshot, lockForUpdate re-validates and blocks it
        $cancelReq = CancelReservationRequest::create(
            "/api/reservations/{$reservation->id}/cancel",
            'POST',
            ['cancellation_reason' => 'Race condition test']
        );
        $cancelReq->setUserResolver(static fn () => $frontDesk);
        $cancelReq->setContainer(app());
        $cancelReq->setRedirector(app('redirect'));
        $cancelReq->validateResolved();

        try {
            app(ReservationController::class)->cancel($cancelReq, $staleConfirmedSnapshot);
            $this->fail('Expected ValidationException when cancelling a checked-in reservation via stale snapshot.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reservation', $e->errors());
        }

        $this->assertSame(ReservationStatus::CHECKED_IN, $reservation->fresh()->status);
    }
}
