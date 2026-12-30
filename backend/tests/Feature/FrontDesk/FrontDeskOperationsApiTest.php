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

    public function test_front_desk_in_house_departures_and_arrivals_expose_accurate_balances_and_summaries(): void
    {
        $manager = User::factory()->manager()->create();

        $deluxe = RoomType::query()->create([
            'name' => 'Deluxe Balance '.uniqid(),
            'base_price' => 3333.33,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $suite = RoomType::query()->create([
            'name' => 'Suite Balance '.uniqid(),
            'base_price' => 5000.50,
            'max_occupancy' => 3,
            'bed_type' => '1 King Bed + Sofa',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $r301 = Room::query()->create(['room_type_id' => $deluxe->id, 'room_number' => '301', 'floor' => 3, 'status' => RoomStatus::OCCUPIED]);
        $r302 = Room::query()->create(['room_type_id' => $deluxe->id, 'room_number' => '302', 'floor' => 3, 'status' => RoomStatus::OCCUPIED]);
        $r303 = Room::query()->create(['room_type_id' => $suite->id, 'room_number' => '303', 'floor' => 3, 'status' => RoomStatus::OCCUPIED]);
        $r304 = Room::query()->create(['room_type_id' => $deluxe->id, 'room_number' => '304', 'floor' => 3, 'status' => RoomStatus::CLEANING]);
        $r305 = Room::query()->create(['room_type_id' => $deluxe->id, 'room_number' => '305', 'floor' => 3, 'status' => RoomStatus::AVAILABLE]);

        $guest = Guest::query()->create([
            'first_name' => 'Lorenzo',
            'last_name' => 'Villanueva',
            'email' => 'lorenzo.'.uniqid().'@example.com',
            'phone' => '+63 917 555 8899',
        ]);

        Sanctum::actingAs($manager);

        // Today in Asia/Manila is 2026-12-20 (from setUp)
        // Res 1: Overdue in-house (check_out 2026-12-19), total 6666.66
        // Paid 3333.33 cash + 1000.00 card - 333.33 refund + 500.00 voided => net_paid 4000.00, outstanding 2666.66
        $b1 = $this->createReservationWithLines($guest, [['room_type' => $deluxe, 'room_id' => $r301->id]], '2026-12-17', '2026-12-19', ReservationStatus::CHECKED_IN);
        $res1 = $b1['reservation'];
        $b1['reservation_rooms'][0]->forceFill(['status' => ReservationRoomStatus::CHECKED_IN, 'checked_in_at' => now()])->save();

        $this->postJson("/api/reservations/{$res1->id}/payments", [
            'amount' => 3333.33,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $cardPmt = $this->postJson("/api/reservations/{$res1->id}/payments", [
            'amount' => 1000.00,
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'FD-CARD-01',
        ])->assertCreated();

        $this->postJson("/api/payments/{$cardPmt->json('data.id')}/refund", [
            'amount' => 333.33,
            'reason' => 'Mini-bar credit',
            'method' => PaymentMethod::CARD->value,
            'reference_number' => 'FD-REF-01',
        ])->assertCreated();

        $voidPmt = $this->postJson("/api/reservations/{$res1->id}/payments", [
            'amount' => 500.00,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $this->postJson("/api/payments/{$voidPmt->json('data.id')}/void", [
            'void_reason' => 'Incorrect tender',
        ])->assertOk();

        // Res 2: Due out today (2026-12-20), total 6666.66 -> settled via split payment (3333.33 + 3333.33) => net_paid 6666.66, outstanding 0
        $b2 = $this->createReservationWithLines($guest, [['room_type' => $deluxe, 'room_id' => $r302->id]], '2026-12-18', '2026-12-20', ReservationStatus::CHECKED_IN);
        $res2 = $b2['reservation'];
        $b2['reservation_rooms'][0]->forceFill(['status' => ReservationRoomStatus::CHECKED_IN, 'checked_in_at' => now()])->save();

        $this->postJson("/api/reservations/{$res2->id}/payments", [
            'amount' => 3333.33,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $this->postJson("/api/reservations/{$res2->id}/payments", [
            'amount' => 3333.33,
            'method' => PaymentMethod::ONLINE->value,
            'reference_number' => 'FD-ONL-02',
        ])->assertCreated();

        // Res 3: Future departure (2026-12-22), total 10001.00 -> 0 payments => net_paid 0, outstanding 10001.00
        $b3 = $this->createReservationWithLines($guest, [['room_type' => $suite, 'room_id' => $r303->id]], '2026-12-20', '2026-12-22', ReservationStatus::CHECKED_IN);
        $res3 = $b3['reservation'];
        $b3['reservation_rooms'][0]->forceFill(['status' => ReservationRoomStatus::CHECKED_IN, 'checked_in_at' => now()])->save();

        // Res 4: Departing today (2026-12-20), already checked_out with partial payment 1000.25 on 3333.33 => net_paid 1000.25, outstanding 2333.08
        $b4 = $this->createReservationWithLines($guest, [['room_type' => $deluxe, 'room_id' => $r304->id]], '2026-12-19', '2026-12-20', ReservationStatus::CHECKED_OUT);
        $res4 = $b4['reservation'];
        $b4['reservation_rooms'][0]->forceFill(['status' => ReservationRoomStatus::CHECKED_OUT, 'checked_out_at' => now()])->save();

        $this->postJson("/api/reservations/{$res4->id}/payments", [
            'amount' => 1000.25,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        // Res 5 & Res 6: Today's arrivals (2026-12-20) — 1 confirmed with room assigned, 1 pending unassigned
        $this->createReservationWithLines($guest, [['room_type' => $deluxe, 'room_id' => $r305->id]], '2026-12-20', '2026-12-22', ReservationStatus::CONFIRMED);
        $this->createReservationWithLines($guest, [['room_type' => $deluxe, 'room_id' => null]], '2026-12-20', '2026-12-22', ReservationStatus::PENDING);

        // 1) In-house paginated (per_page=1) still reports full summary across all 3 checked-in stays
        $inHousePage1 = $this->getJson('/api/front-desk/in-house?per_page=1&page=1')->assertOk();
        $inHousePage1->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('summary', [
                'total' => 3,
                'due_out_today' => 1,
                'overdue' => 1,
                'with_balance' => 2,
                'settled' => 1,
                'total_outstanding_balance' => 12667.66,
            ]);

        // Verify per-row centavo-exact net_paid and outstanding_balance on full in-house list
        $inHouseAll = $this->getJson('/api/front-desk/in-house?per_page=10')->assertOk();
        $inHouseById = collect($inHouseAll->json('data'))->keyBy('id');

        $this->assertEquals(4000.00, $inHouseById[$res1->id]['net_paid']);
        $this->assertEquals(2666.66, $inHouseById[$res1->id]['outstanding_balance']);

        $this->assertEquals(6666.66, $inHouseById[$res2->id]['net_paid']);
        $this->assertEquals(0.00, $inHouseById[$res2->id]['outstanding_balance']);

        $this->assertEquals(0.00, $inHouseById[$res3->id]['net_paid']);
        $this->assertEquals(10001.00, $inHouseById[$res3->id]['outstanding_balance']);

        // 2) Departures for 2026-12-20 expose accurate per-row balances and date-scoped summary
        $departures = $this->getJson('/api/front-desk/departures?date=2026-12-20')->assertOk();
        $departures->assertJsonCount(2, 'data')
            ->assertJsonPath('summary', [
                'date' => '2026-12-20',
                'total' => 2,
                'checked_in' => 1,
                'checked_out' => 1,
                'with_balance' => 1,
                'settled' => 1,
                'total_outstanding_balance' => 2333.08,
            ]);

        $departuresById = collect($departures->json('data'))->keyBy('id');
        $this->assertEquals(6666.66, $departuresById[$res2->id]['net_paid']);
        $this->assertEquals(0.00, $departuresById[$res2->id]['outstanding_balance']);
        $this->assertEquals(1000.25, $departuresById[$res4->id]['net_paid']);
        $this->assertEquals(2333.08, $departuresById[$res4->id]['outstanding_balance']);

        // 3) Arrivals summary covers confirmed/pending/ready_with_rooms and does NOT leak balance attributes
        $arrivals = $this->getJson('/api/front-desk/arrivals?date=2026-12-20')->assertOk();
        $arrivals->assertJsonCount(2, 'data')
            ->assertJsonPath('summary', [
                'date' => '2026-12-20',
                'total' => 2,
                'confirmed' => 1,
                'pending' => 1,
                'ready_with_rooms' => 1,
            ]);

        $this->assertArrayNotHasKey('net_paid', $arrivals->json('data.0'));
        $this->assertArrayNotHasKey('outstanding_balance', $arrivals->json('data.0'));

        // 4) Backward compatibility: standard GET /api/reservations omits Front Desk balance attributes
        $reservationsIndex = $this->getJson('/api/reservations')->assertOk();
        $this->assertArrayNotHasKey('net_paid', $reservationsIndex->json('data.0'));
        $this->assertArrayNotHasKey('outstanding_balance', $reservationsIndex->json('data.0'));
    }

    public function test_front_desk_summaries_handle_pending_assigned_partial_multi_room_search_and_overpaid_stays(): void
    {
        $manager = User::factory()->manager()->create();

        $deluxe = RoomType::query()->create([
            'name' => 'Deluxe Edge '.uniqid(),
            'base_price' => 3500.00,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $r401 = Room::query()->create(['room_type_id' => $deluxe->id, 'room_number' => '401', 'floor' => 4, 'status' => RoomStatus::AVAILABLE]);
        $r402 = Room::query()->create(['room_type_id' => $deluxe->id, 'room_number' => '402', 'floor' => 4, 'status' => RoomStatus::AVAILABLE]);
        $r403 = Room::query()->create(['room_type_id' => $deluxe->id, 'room_number' => '403', 'floor' => 4, 'status' => RoomStatus::AVAILABLE]);
        $r404 = Room::query()->create(['room_type_id' => $deluxe->id, 'room_number' => '404', 'floor' => 4, 'status' => RoomStatus::AVAILABLE]);
        $r405 = Room::query()->create(['room_type_id' => $deluxe->id, 'room_number' => '405', 'floor' => 4, 'status' => RoomStatus::OCCUPIED]);
        $r406 = Room::query()->create(['room_type_id' => $deluxe->id, 'room_number' => '406', 'floor' => 4, 'status' => RoomStatus::OCCUPIED]);

        $guestAlpha = Guest::query()->create([
            'first_name' => 'Clarissa',
            'last_name' => 'Mendoza',
            'email' => 'clarissa.'.uniqid().'@example.com',
            'phone' => '+63 917 444 1001',
        ]);

        $guestBeta = Guest::query()->create([
            'first_name' => 'Hector',
            'last_name' => 'Soriano',
            'email' => 'hector.'.uniqid().'@example.com',
            'phone' => '+63 917 444 2002',
        ]);

        Sanctum::actingAs($manager);

        // Arrivals on 2026-12-20:
        // A) Pending arrival WITH pre-assigned room -> must NOT count as ready_with_rooms
        $this->createReservationWithLines($guestAlpha, [['room_type' => $deluxe, 'room_id' => $r401->id]], '2026-12-20', '2026-12-22', ReservationStatus::PENDING);

        // B) Confirmed multi-room arrival (1 assigned, 1 unassigned) -> must NOT count as ready_with_rooms
        $this->createReservationWithLines(
            $guestAlpha,
            [
                ['room_type' => $deluxe, 'room_id' => $r402->id],
                ['room_type' => $deluxe, 'room_id' => null],
            ],
            '2026-12-20',
            '2026-12-22',
            ReservationStatus::CONFIRMED
        );

        // C) Confirmed multi-room arrival (BOTH rooms assigned) -> MUST count as ready_with_rooms
        $this->createReservationWithLines(
            $guestBeta,
            [
                ['room_type' => $deluxe, 'room_id' => $r403->id],
                ['room_type' => $deluxe, 'room_id' => $r404->id],
            ],
            '2026-12-20',
            '2026-12-22',
            ReservationStatus::CONFIRMED
        );

        $this->getJson('/api/front-desk/arrivals?date=2026-12-20')
            ->assertOk()
            ->assertJsonPath('summary', [
                'date' => '2026-12-20',
                'total' => 3,
                'confirmed' => 2,
                'pending' => 1,
                'ready_with_rooms' => 1,
            ]);

        // In-house & Departures on 2026-12-20:
        // Stay 1 (Alpha): Overpaid stay — paid 5000.00 before stay total was reduced to 3500.00 => net_paid 5000, outstanding 0, settled
        $stayOverpaid = $this->createReservationWithLines($guestAlpha, [['room_type' => $deluxe, 'room_id' => $r405->id]], '2026-12-18', '2026-12-20', ReservationStatus::CHECKED_IN);
        $resOverpaid = $stayOverpaid['reservation']; // initial total 7000.00
        $stayOverpaid['reservation_rooms'][0]->forceFill(['status' => ReservationRoomStatus::CHECKED_IN, 'checked_in_at' => now()])->save();

        $this->postJson("/api/reservations/{$resOverpaid->id}/payments", [
            'amount' => 5000.00,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        // Simulate reduced stay total (3500.00) leaving net_paid (5000.00) > total_amount (3500.00)
        $resOverpaid->forceFill([
            'total_amount' => 3500.00,
            'payment_status' => PaymentStatus::PAID,
        ])->save();

        // Stay 2 (Beta): Unpaid stay departing 2026-12-20, total 7000.00 => net_paid 0, outstanding 7000.00
        $stayUnpaid = $this->createReservationWithLines($guestBeta, [['room_type' => $deluxe, 'room_id' => $r406->id]], '2026-12-18', '2026-12-20', ReservationStatus::CHECKED_IN);
        $resUnpaid = $stayUnpaid['reservation'];
        $stayUnpaid['reservation_rooms'][0]->forceFill(['status' => ReservationRoomStatus::CHECKED_IN, 'checked_in_at' => now()])->save();

        // Full in-house summary: overpaid stay clamps to 0 and does NOT offset Stay 2's 7000.00 balance
        $inHouseAll = $this->getJson('/api/front-desk/in-house')->assertOk();
        $inHouseAll->assertJsonPath('summary', [
            'total' => 2,
            'due_out_today' => 2,
            'overdue' => 0,
            'with_balance' => 1,
            'settled' => 1,
            'total_outstanding_balance' => 7000,
        ]);

        $inHouseById = collect($inHouseAll->json('data'))->keyBy('id');
        $this->assertEquals(5000.00, $inHouseById[$resOverpaid->id]['net_paid']);
        $this->assertEquals(0.00, $inHouseById[$resOverpaid->id]['outstanding_balance']);

        // Search-filtered in-house summary matches only Clarissa (overpaid / settled)
        $this->getJson('/api/front-desk/in-house?search=Clarissa')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary', [
                'total' => 1,
                'due_out_today' => 1,
                'overdue' => 0,
                'with_balance' => 0,
                'settled' => 1,
                'total_outstanding_balance' => 0,
            ]);

        // Search-filtered departures summary matches only Hector (unpaid 7000.00)
        $this->getJson('/api/front-desk/departures?date=2026-12-20&search=Hector')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary', [
                'date' => '2026-12-20',
                'total' => 1,
                'checked_in' => 1,
                'checked_out' => 0,
                'with_balance' => 1,
                'settled' => 0,
                'total_outstanding_balance' => 7000,
            ]);
    }

    public function test_flexible_payment_workflow_allows_unpaid_partial_and_paid_check_in_and_enforces_checkout_settlement_or_authorized_override(): void
    {
        $frontDesk = User::factory()->create();
        $manager = User::factory()->manager()->create();
        $fx = $this->seedHotelFixture();

        $r103 = Room::query()->create([
            'room_type_id' => $fx['deluxe']->id,
            'room_number' => '103',
            'floor' => 1,
            'status' => RoomStatus::AVAILABLE,
        ]);

        // 1) Unpaid reservation -> check-in succeeds with zero payment records created
        $unpaidBooking = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r101']->id],
        ]);
        $unpaidRes = $unpaidBooking['reservation'];

        Sanctum::actingAs($frontDesk);
        $this->postJson("/api/reservations/{$unpaidRes->id}/check-in", [])
            ->assertOk()
            ->assertJsonPath('data.status', ReservationStatus::CHECKED_IN->value)
            ->assertJsonPath('data.payment_status', PaymentStatus::UNPAID->value);
        $this->assertDatabaseMissing('payments', ['reservation_id' => $unpaidRes->id]);

        // 2) Partially paid reservation -> check-in succeeds
        $partialBooking = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $fx['r102']->id],
        ]);
        $partialRes = $partialBooking['reservation'];
        $this->postJson("/api/reservations/{$partialRes->id}/payments", [
            'amount' => 3500.00,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $this->postJson("/api/reservations/{$partialRes->id}/check-in", [])
            ->assertOk()
            ->assertJsonPath('data.status', ReservationStatus::CHECKED_IN->value)
            ->assertJsonPath('data.payment_status', PaymentStatus::PARTIAL->value);

        // 3) Paid reservation -> check-in succeeds
        $paidBooking = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $r103->id],
        ]);
        $paidRes = $paidBooking['reservation'];
        $this->postJson("/api/reservations/{$paidRes->id}/payments", [
            'amount' => 7000.00,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $this->postJson("/api/reservations/{$paidRes->id}/check-in", [])
            ->assertOk()
            ->assertJsonPath('data.status', ReservationStatus::CHECKED_IN->value)
            ->assertJsonPath('data.payment_status', PaymentStatus::PAID->value);

        // 4) Unpaid & partially paid reservations -> standard check-out is blocked (422)
        $this->postJson("/api/reservations/{$unpaidRes->id}/check-out", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);
        $this->postJson("/api/reservations/{$partialRes->id}/check-out", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment']);

        // 5) Unauthorized user (Front Desk) -> cannot override unpaid checkout (403)
        $this->postJson("/api/reservations/{$unpaidRes->id}/check-out", [
            'allow_unpaid_override' => true,
            'override_reason' => 'Front desk attempt without permission',
        ])->assertForbidden();
        $this->assertSame(ReservationStatus::CHECKED_IN, $unpaidRes->fresh()->status);

        // 6) Partial payment during stay -> balance updates correctly (7000 -> 3500)
        $this->postJson("/api/reservations/{$unpaidRes->id}/payments", [
            'amount' => 3500.00,
            'method' => PaymentMethod::ONLINE->value,
            'reference_number' => 'DEMO-ONLINE-GCASH-20261220-STAY01',
        ])
            ->assertCreated()
            ->assertJsonPath('summary.payment_status', PaymentStatus::PARTIAL->value)
            ->assertJsonPath('summary.outstanding_balance', 3500);

        // 7) Full settlement before checkout -> normal checkout succeeds
        $this->postJson("/api/reservations/{$unpaidRes->id}/payments", [
            'amount' => 3500.00,
            'method' => PaymentMethod::CASH->value,
        ])
            ->assertCreated()
            ->assertJsonPath('summary.payment_status', PaymentStatus::PAID->value)
            ->assertJsonPath('summary.outstanding_balance', 0);

        $this->postJson("/api/reservations/{$unpaidRes->id}/check-out", [])
            ->assertOk()
            ->assertJsonPath('data.status', ReservationStatus::CHECKED_OUT->value)
            ->assertJsonPath('unpaid_override', false);

        // 8) Authorized unpaid checkout override (Manager with payments.void) -> succeeds and is audit-logged
        Sanctum::actingAs($manager);
        $this->postJson("/api/reservations/{$partialRes->id}/check-out", [
            'allow_unpaid_override' => true,
            'override_reason' => 'Approved corporate billing settlement',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', ReservationStatus::CHECKED_OUT->value)
            ->assertJsonPath('unpaid_override', true);

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => Reservation::class,
            'subject_id' => $partialRes->id,
            'event' => 'unpaid_checkout_override',
            'causer_id' => $manager->id,
        ]);

        // 9) Staff user with front_desk.check_in but WITHOUT payments.view can still list arrivals and check in unpaid stays cleanly
        $r104 = Room::query()->create([
            'room_type_id' => $fx['deluxe']->id,
            'room_number' => '104',
            'floor' => 1,
            'status' => RoomStatus::AVAILABLE,
        ]);
        $noPayViewBooking = $this->createReservationWithLines($fx['guest'], [
            ['room_type' => $fx['deluxe'], 'room_id' => $r104->id],
        ]);
        $noPayViewRes = $noPayViewBooking['reservation'];

        $fdRole = Role::query()->where('slug', UserRole::FRONT_DESK->value)->firstOrFail();
        $payViewPerm = Permission::query()->where('name', 'payments.view')->firstOrFail();
        $fdRole->permissions()->detach($payViewPerm->id);
        $frontDesk->flushPermissionCache();

        Sanctum::actingAs($frontDesk);
        $this->getJson("/api/reservations/{$noPayViewRes->id}/payments")->assertForbidden();
        $this->getJson('/api/front-desk/arrivals')->assertOk();
        $this->postJson("/api/reservations/{$noPayViewRes->id}/check-in", [])
            ->assertOk()
            ->assertJsonPath('data.status', ReservationStatus::CHECKED_IN->value)
            ->assertJsonPath('data.payment_status', PaymentStatus::UNPAID->value);
    }
}
