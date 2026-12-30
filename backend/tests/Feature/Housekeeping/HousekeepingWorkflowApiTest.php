<?php

namespace Tests\Feature\Housekeeping;

use App\Enums\EmploymentStatus;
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
use App\Enums\StaffDepartment;
use App\Enums\UserRole;
use App\Http\Resources\HousekeepingTaskResource;
use App\Models\Guest;
use App\Models\HousekeepingTask;
use App\Models\MaintenanceRequest;
use App\Models\Permission;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\StaffProfile;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HousekeepingWorkflowApiTest extends TestCase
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
     * @return array{roomType: RoomType, room: Room, hkStaff: StaffProfile, inactiveHk: StaffProfile, maintStaff: StaffProfile}
     */
    private function seedFixture(): array
    {
        $roomType = RoomType::query()->create([
            'name' => 'Deluxe '.uniqid(),
            'base_price' => 3500.00,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $room = Room::query()->create([
            'room_type_id' => $roomType->id,
            'room_number' => '301',
            'floor' => 3,
            'status' => RoomStatus::AVAILABLE,
        ]);

        $hkStaff = StaffProfile::query()->create([
            'employee_number' => 'EMP-HK-001',
            'first_name' => 'Elena',
            'last_name' => 'Mendoza',
            'department' => StaffDepartment::HOUSEKEEPING,
            'position' => 'Room Attendant',
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $inactiveHk = StaffProfile::query()->create([
            'employee_number' => 'EMP-HK-002',
            'first_name' => 'Rosa',
            'last_name' => 'Cruz',
            'department' => StaffDepartment::HOUSEKEEPING,
            'position' => 'Room Attendant',
            'employment_status' => EmploymentStatus::INACTIVE,
        ]);

        $maintStaff = StaffProfile::query()->create([
            'employee_number' => 'EMP-MNT-001',
            'first_name' => 'Carlos',
            'last_name' => 'Bautista',
            'department' => StaffDepartment::MAINTENANCE,
            'position' => 'Technician',
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        return compact('roomType', 'room', 'hkStaff', 'inactiveHk', 'maintStaff');
    }

    public function test_unauthenticated_and_unauthorized_requests_are_rejected_on_housekeeping_endpoints(): void
    {
        $fx = $this->seedFixture();
        $task = HousekeepingTask::query()->create([
            'task_code' => 'HK-000001',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::PENDING,
        ]);

        $this->getJson('/api/housekeeping-tasks')->assertUnauthorized();
        $this->postJson('/api/housekeeping-tasks', [])->assertUnauthorized();
        $this->postJson("/api/housekeeping-tasks/{$task->id}/assign", [])->assertUnauthorized();
        $this->postJson("/api/housekeeping-tasks/{$task->id}/start", [])->assertUnauthorized();
        $this->postJson("/api/housekeeping-tasks/{$task->id}/confirm-readiness", [])->assertUnauthorized();

        // Front desk CANNOT assign or cancel housekeeping tasks (Admin/Manager only)
        $frontDesk = User::factory()->create();
        Sanctum::actingAs($frontDesk);

        $this->getJson('/api/housekeeping-tasks')->assertOk();
        $this->postJson("/api/housekeeping-tasks/{$task->id}/assign", [
            'assigned_staff_id' => $fx['hkStaff']->id,
        ])->assertForbidden();
        $this->postJson("/api/housekeeping-tasks/{$task->id}/cancel", [
            'reason' => 'Not allowed',
        ])->assertForbidden();
        // Front desk also cannot inline-assign on create
        $this->postJson('/api/housekeeping-tasks', [
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::INSPECTION->value,
            'assigned_staff_id' => $fx['hkStaff']->id,
        ])->assertForbidden();

        // Revoke housekeeping.confirm_readiness dynamically -> immediately 403
        $fdRole = Role::query()->where('slug', UserRole::FRONT_DESK->value)->firstOrFail();
        $confirmPerm = Permission::query()->where('name', 'housekeeping.confirm_readiness')->firstOrFail();
        $fdRole->permissions()->detach($confirmPerm->id);
        $frontDesk->flushPermissionCache();

        $this->postJson("/api/housekeeping-tasks/{$task->id}/confirm-readiness", [])->assertForbidden();
    }

    public function test_full_housekeeping_lifecycle_validates_staff_eligibility_transitions_and_filtering(): void
    {
        $manager = User::factory()->manager()->create();
        $frontDesk = User::factory()->create();
        $fx = $this->seedFixture();

        Sanctum::actingAs($frontDesk);

        // 1) Create a cleaning task on available room 301 -> room transitions available -> cleaning
        $created = $this->postJson('/api/housekeeping-tasks', [
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING->value,
            'priority' => HousekeepingPriority::HIGH->value,
            'notes' => 'Deep clean requested',
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.task_code', 'HK-000001')
            ->assertJsonPath('data.status', HousekeepingTaskStatus::PENDING->value)
            ->assertJsonPath('data.assigned_staff_id', null)
            ->assertJsonPath('data.room.status', RoomStatus::CLEANING->value);

        $taskId = (int) $created->json('data.id');
        $this->assertSame(RoomStatus::CLEANING, $fx['room']->fresh()->status);

        // Duplicate open task of same type on same room is rejected
        $this->postJson('/api/housekeeping-tasks', [
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['task_type']);

        // Cannot start unassigned task
        $this->postJson("/api/housekeeping-tasks/{$taskId}/start", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assigned_staff_id']);

        // Cannot skip directly to report-completion or confirm-readiness from pending
        $this->postJson("/api/housekeeping-tasks/{$taskId}/report-completion", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
        $this->postJson("/api/housekeeping-tasks/{$taskId}/confirm-readiness", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        // 2) Manager assigns staff: reject maintenance staff & inactive housekeeping staff
        Sanctum::actingAs($manager);

        $this->postJson("/api/housekeeping-tasks/{$taskId}/assign", [
            'assigned_staff_id' => $fx['maintStaff']->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assigned_staff_id']);

        $this->postJson("/api/housekeeping-tasks/{$taskId}/assign", [
            'assigned_staff_id' => $fx['inactiveHk']->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assigned_staff_id']);

        // Assign eligible active non-login housekeeping staff
        $this->postJson("/api/housekeeping-tasks/{$taskId}/assign", [
            'assigned_staff_id' => $fx['hkStaff']->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.assigned_staff_id', $fx['hkStaff']->id)
            ->assertJsonPath('data.assigned_by', $manager->id);

        // Filter queries work (status, assigned_staff_id, room_id, task_type, scheduled_for)
        $this->getJson("/api/housekeeping-tasks?status=pending&assigned_staff_id={$fx['hkStaff']->id}&room_id={$fx['room']->id}&task_type=cleaning&scheduled_for=2026-12-20")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $taskId);

        // 3) Start task -> in_progress
        $this->postJson("/api/housekeeping-tasks/{$taskId}/start", [])
            ->assertOk()
            ->assertJsonPath('data.status', HousekeepingTaskStatus::IN_PROGRESS->value);

        // Cannot jump directly from in_progress to completed without reporting completion first
        $this->postJson("/api/housekeeping-tasks/{$taskId}/confirm-readiness", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        // 4) Report completion -> awaiting_inspection (room stays cleaning!)
        Sanctum::actingAs($frontDesk);
        $this->postJson("/api/housekeeping-tasks/{$taskId}/report-completion", [
            'completion_notes' => 'Linens replaced, bathroom sanitized.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', HousekeepingTaskStatus::AWAITING_INSPECTION->value)
            ->assertJsonPath('data.completed_by', $frontDesk->id)
            ->assertJsonPath('data.completion_notes', 'Linens replaced, bathroom sanitized.');

        $this->assertSame(RoomStatus::CLEANING, $fx['room']->fresh()->status);

        // 5) Confirm readiness -> completed AND room flips cleaning -> available
        $this->postJson("/api/housekeeping-tasks/{$taskId}/confirm-readiness", [
            'verification_notes' => 'Inspected and ready for next arrival.',
        ])
            ->assertOk()
            ->assertJsonPath('room_marked_available', true)
            ->assertJsonPath('data.status', HousekeepingTaskStatus::COMPLETED->value)
            ->assertJsonPath('data.verified_by', $frontDesk->id)
            ->assertJsonPath('data.room.status', RoomStatus::AVAILABLE->value);

        $this->assertSame(RoomStatus::AVAILABLE, $fx['room']->fresh()->status);

        // 6) Completed task cannot be reopened via unified status endpoint
        $this->patchJson("/api/housekeeping-tasks/{$taskId}/status", [
            'status' => HousekeepingTaskStatus::IN_PROGRESS->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->assertDatabaseHas('room_status_logs', [
            'room_id' => $fx['room']->id,
            'from_status' => RoomStatus::CLEANING->value,
            'to_status' => RoomStatus::AVAILABLE->value,
            'source_type' => HousekeepingTask::class,
            'source_id' => $taskId,
        ]);
    }

    public function test_multiple_housekeeping_tasks_and_open_maintenance_and_occupied_rooms_block_premature_availability(): void
    {
        $manager = User::factory()->manager()->create();
        $fx = $this->seedFixture();
        $fx['room']->update(['status' => RoomStatus::CLEANING]);

        Sanctum::actingAs($manager);

        // Create TWO distinct open tasks on Room 301: cleaning + inspection
        $t1 = $this->postJson('/api/housekeeping-tasks', [
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING->value,
            'assigned_staff_id' => $fx['hkStaff']->id,
        ])->assertCreated()->json('data.id');

        $t2 = $this->postJson('/api/housekeeping-tasks', [
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::INSPECTION->value,
            'assigned_staff_id' => $fx['hkStaff']->id,
        ])->assertCreated()->json('data.id');

        // Complete and confirm readiness on t1 -> t2 is STILL open -> room MUST stay cleaning!
        $this->postJson("/api/housekeeping-tasks/{$t1}/start", [])->assertOk();
        $this->postJson("/api/housekeeping-tasks/{$t1}/report-completion", ['completion_notes' => 'Cleaned'])->assertOk();
        $this->postJson("/api/housekeeping-tasks/{$t1}/confirm-readiness", ['verification_notes' => 'Step 1 ok'])
            ->assertOk()
            ->assertJsonPath('room_marked_available', false);

        $this->assertSame(RoomStatus::CLEANING, $fx['room']->fresh()->status);

        // Add an open maintenance request on Room 301 (even non-OOS) -> completing t2 MUST NOT mark room available!
        $maint = MaintenanceRequest::query()->create([
            'request_code' => 'MNT-800001',
            'location_type' => MaintenanceLocationType::GUEST_ROOM,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::PLUMBING,
            'description' => 'Dripping sink faucet',
            'priority' => MaintenancePriority::NORMAL,
            'status' => MaintenanceRequestStatus::PENDING,
            'room_out_of_service' => false,
        ]);

        $this->postJson("/api/housekeeping-tasks/{$t2}/start", [])->assertOk();
        $this->postJson("/api/housekeeping-tasks/{$t2}/report-completion", ['completion_notes' => 'Inspected'])->assertOk();
        $this->postJson("/api/housekeeping-tasks/{$t2}/confirm-readiness", ['verification_notes' => 'Clean ok'])
            ->assertOk()
            ->assertJsonPath('room_marked_available', false);

        $this->assertSame(RoomStatus::CLEANING, $fx['room']->fresh()->status);

        // Close maintenance, then create a final room_preparation task -> completing it now marks room available
        $maint->update([
            'status' => MaintenanceRequestStatus::COMPLETED,
            'resolution_notes' => 'Washer replaced',
            'started_at' => now()->subHour(),
            'completed_at' => now()->subMinutes(10),
            'verified_at' => now(),
        ]);

        $t3 = $this->postJson('/api/housekeeping-tasks', [
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::ROOM_PREPARATION->value,
            'assigned_staff_id' => $fx['hkStaff']->id,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/housekeeping-tasks/{$t3}/start", [])->assertOk();
        $this->postJson("/api/housekeeping-tasks/{$t3}/report-completion", ['completion_notes' => 'Prepped'])->assertOk();
        $this->postJson("/api/housekeeping-tasks/{$t3}/confirm-readiness", ['verification_notes' => 'All clear'])
            ->assertOk()
            ->assertJsonPath('room_marked_available', true);

        $this->assertSame(RoomStatus::AVAILABLE, $fx['room']->fresh()->status);

        // Occupied room MUST NEVER be made available through housekeeping
        $fx['room']->update(['status' => RoomStatus::OCCUPIED]);
        $stayover = $this->postJson('/api/housekeeping-tasks', [
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::ROOM_PREPARATION->value,
            'assigned_staff_id' => $fx['hkStaff']->id,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/housekeeping-tasks/{$stayover}/start", [])->assertOk();
        $this->postJson("/api/housekeeping-tasks/{$stayover}/report-completion", ['completion_notes' => 'Fresh towels'])->assertOk();
        $this->postJson("/api/housekeeping-tasks/{$stayover}/confirm-readiness", ['verification_notes' => 'Stayover ok'])
            ->assertOk()
            ->assertJsonPath('room_marked_available', false);

        $this->assertSame(RoomStatus::OCCUPIED, $fx['room']->fresh()->status);
    }

    public function test_phase_2e_checkout_generated_housekeeping_task_completes_end_to_end_and_restores_room_availability(): void
    {
        $manager = User::factory()->manager()->create();
        $frontDesk = User::factory()->create();
        $fx = $this->seedFixture();

        $guest = Guest::query()->create([
            'first_name' => 'Miguel',
            'last_name' => 'Santos',
            'email' => 'miguel@example.com',
            'phone' => '+63 917 555 2020',
        ]);

        $reservation = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-4401',
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 2,
            'status' => ReservationStatus::CONFIRMED,
            'payment_status' => PaymentStatus::UNPAID,
            'total_amount' => 7000.00,
        ]);

        ReservationRoom::query()->create([
            'reservation_id' => $reservation->id,
            'room_type_id' => $fx['roomType']->id,
            'room_id' => $fx['room']->id,
            'rate_per_night' => 3500.00,
            'subtotal' => 7000.00,
            'status' => ReservationRoomStatus::RESERVED,
        ]);

        // Front Desk checks in, settles payment, and checks out -> room becomes cleaning + unassigned HK task created
        Sanctum::actingAs($frontDesk);
        $this->postJson("/api/reservations/{$reservation->id}/check-in", [])->assertOk();
        $this->postJson("/api/reservations/{$reservation->id}/payments", [
            'amount' => 7000,
            'method' => PaymentMethod::CASH->value,
        ])->assertCreated();

        $checkout = $this->postJson("/api/reservations/{$reservation->id}/check-out", [])->assertOk();
        $autoTaskId = (int) $checkout->json('housekeeping_tasks.0.id');
        $this->assertSame(RoomStatus::CLEANING, $fx['room']->fresh()->status);

        // Manual PATCH /api/rooms/{id}/status to available is STILL blocked by Phase 2B while task is open
        $this->patchJson("/api/rooms/{$fx['room']->id}/status", [
            'status' => RoomStatus::AVAILABLE->value,
            'reason' => 'Trying to bypass housekeeping',
        ])->assertUnprocessable();

        // Manager assigns housekeeping employee
        Sanctum::actingAs($manager);
        $this->postJson("/api/housekeeping-tasks/{$autoTaskId}/assign", [
            'assigned_staff_id' => $fx['hkStaff']->id,
        ])->assertOk();

        // Front Desk records start, reported completion, and readiness confirmation -> room becomes available!
        Sanctum::actingAs($frontDesk);
        $this->postJson("/api/housekeeping-tasks/{$autoTaskId}/start", [])->assertOk();
        $this->postJson("/api/housekeeping-tasks/{$autoTaskId}/report-completion", [
            'completion_notes' => 'Turnover cleaning finished.',
        ])->assertOk();
        $this->postJson("/api/housekeeping-tasks/{$autoTaskId}/confirm-readiness", [
            'verification_notes' => 'Verified clean and ready.',
        ])
            ->assertOk()
            ->assertJsonPath('room_marked_available', true);

        $this->assertSame(RoomStatus::AVAILABLE, $fx['room']->fresh()->status);
    }

    public function test_creating_cleaning_task_does_not_transition_room_with_active_checked_in_stay(): void
    {
        $frontDesk = User::factory()->create();
        $fx = $this->seedFixture();

        $guest = Guest::query()->create([
            'first_name' => 'Liza',
            'last_name' => 'Tan',
            'email' => 'liza.'.uniqid().'@example.com',
            'phone' => '+63 917 555 3030',
        ]);

        $reservation = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-4499',
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 1,
            'status' => ReservationStatus::CHECKED_IN,
            'payment_status' => PaymentStatus::PAID,
            'total_amount' => 7000.00,
        ]);

        // Active checked-in stay exists on Room 301 even if rooms.status drifted to available
        ReservationRoom::query()->create([
            'reservation_id' => $reservation->id,
            'room_type_id' => $fx['roomType']->id,
            'room_id' => $fx['room']->id,
            'rate_per_night' => 3500.00,
            'subtotal' => 7000.00,
            'status' => ReservationRoomStatus::CHECKED_IN,
            'checked_in_at' => now(),
        ]);

        $this->assertSame(RoomStatus::AVAILABLE, $fx['room']->fresh()->status);

        Sanctum::actingAs($frontDesk);

        $this->postJson('/api/housekeeping-tasks', [
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING->value,
            'notes' => 'Stayover refresh',
        ])
            ->assertCreated()
            ->assertJsonPath('data.room.status', RoomStatus::AVAILABLE->value);

        $this->assertSame(RoomStatus::AVAILABLE, $fx['room']->fresh()->status);
    }

    public function test_index_returns_global_summary_across_pagination_and_filters_and_serializes_room_type_conditionally(): void
    {
        $frontDesk = User::factory()->create();
        $fx = $this->seedFixture();

        $suiteType = RoomType::query()->create([
            'name' => 'Executive Suite '.uniqid(),
            'base_price' => 7500.00,
            'max_occupancy' => 4,
            'bed_type' => '2 Queen Beds',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $room2 = Room::query()->create([
            'room_type_id' => $suiteType->id,
            'room_number' => '402',
            'floor' => 4,
            'status' => RoomStatus::CLEANING,
        ]);

        Sanctum::actingAs($frontDesk);

        // Empty table returns zeroed summary
        $this->getJson('/api/housekeeping-tasks')
            ->assertOk()
            ->assertJsonPath('summary', [
                'total' => 0,
                'pending' => 0,
                'in_progress' => 0,
                'awaiting_inspection' => 0,
                'completed' => 0,
                'cancelled' => 0,
                'unassigned_open' => 0,
                'high_priority_open' => 0,
            ]);

        // Seed 6 tasks spanning all 5 statuses + open/closed priority & assignment edge cases
        $pendingUnassignedHigh = HousekeepingTask::query()->create([
            'task_code' => 'HK-900001',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::HIGH,
            'status' => HousekeepingTaskStatus::PENDING,
            'assigned_staff_id' => null,
            'scheduled_for' => '2026-12-20',
        ]);

        HousekeepingTask::query()->create([
            'task_code' => 'HK-900002',
            'room_id' => $room2->id,
            'task_type' => HousekeepingTaskType::ROOM_PREPARATION,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::IN_PROGRESS,
            'assigned_staff_id' => $fx['hkStaff']->id,
            'scheduled_for' => '2026-12-20',
            'started_at' => now(),
        ]);

        HousekeepingTask::query()->create([
            'task_code' => 'HK-900003',
            'room_id' => $room2->id,
            'task_type' => HousekeepingTaskType::INSPECTION,
            'priority' => HousekeepingPriority::HIGH,
            'status' => HousekeepingTaskStatus::AWAITING_INSPECTION,
            'assigned_staff_id' => null,
            'scheduled_for' => '2026-12-20',
            'completed_at' => now(),
        ]);

        // Completed & cancelled tasks that are unassigned or high-priority must NOT increment *_open counters
        HousekeepingTask::query()->create([
            'task_code' => 'HK-900004',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::HIGH,
            'status' => HousekeepingTaskStatus::COMPLETED,
            'assigned_staff_id' => null,
            'scheduled_for' => '2026-12-19',
            'completed_at' => now()->subDay(),
            'verified_at' => now()->subDay(),
        ]);

        HousekeepingTask::query()->create([
            'task_code' => 'HK-900005',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::INSPECTION,
            'priority' => HousekeepingPriority::HIGH,
            'status' => HousekeepingTaskStatus::CANCELLED,
            'assigned_staff_id' => null,
            'scheduled_for' => '2026-12-19',
        ]);

        HousekeepingTask::query()->create([
            'task_code' => 'HK-900006',
            'room_id' => $room2->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::LOW,
            'status' => HousekeepingTaskStatus::PENDING,
            'assigned_staff_id' => $fx['hkStaff']->id,
            'scheduled_for' => '2026-12-21',
        ]);

        $expectedSummary = [
            'total' => 6,
            'pending' => 2,
            'in_progress' => 1,
            'awaiting_inspection' => 1,
            'completed' => 1,
            'cancelled' => 1,
            'unassigned_open' => 2,
            'high_priority_open' => 2,
        ];

        // Page 1 & Page 2 preserve identical global summary and include room.room_type
        $page1 = $this->getJson('/api/housekeeping-tasks?per_page=2&page=1')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 6)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('summary', $expectedSummary);

        $firstRow = $page1->json('data.0');
        $this->assertSame($suiteType->id, $firstRow['room']['room_type']['id']);
        $this->assertSame($suiteType->name, $firstRow['room']['room_type']['name']);

        $this->getJson('/api/housekeeping-tasks?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('summary', $expectedSummary);

        // Status, priority, unassigned, and search filters narrow data/meta while keeping global summary intact
        $this->getJson('/api/housekeeping-tasks?status=pending&assigned_staff_id=unassigned&search=HK-900001')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.task_code', 'HK-900001')
            ->assertJsonPath('data.0.room.room_type.id', $fx['roomType']->id)
            ->assertJsonPath('data.0.room.room_type.name', $fx['roomType']->name)
            ->assertJsonPath('summary', $expectedSummary);

        // Show endpoint also eager-loads room.roomType
        $this->getJson("/api/housekeeping-tasks/{$pendingUnassignedHigh->id}")
            ->assertOk()
            ->assertJsonPath('data.room.room_type.id', $fx['roomType']->id)
            ->assertJsonPath('data.room.room_type.name', $fx['roomType']->name);

        // Backward compatibility: when room is loaded WITHOUT roomType (e.g., checkout response), room_type key is omitted
        $taskWithoutRoomType = HousekeepingTask::query()->with('room')->findOrFail($pendingUnassignedHigh->id);
        $serialized = (new HousekeepingTaskResource($taskWithoutRoomType))->resolve();
        $this->assertArrayHasKey('room', $serialized);
        $this->assertArrayNotHasKey('room_type', $serialized['room']);
    }

    public function test_cancellation_requires_reason_respects_permissions_preserves_audit_and_blocks_terminal_states(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->manager()->create();
        $frontDesk = User::factory()->create();
        $fx = $this->seedFixture();

        $pending = HousekeepingTask::query()->create([
            'task_code' => 'HK-950001',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::PENDING,
            'notes' => 'Original cleaning note',
        ]);

        $inProgress = HousekeepingTask::query()->create([
            'task_code' => 'HK-950002',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::ROOM_PREPARATION,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::IN_PROGRESS,
            'assigned_staff_id' => $fx['hkStaff']->id,
            'started_at' => now()->subMinutes(15),
        ]);

        $awaiting = HousekeepingTask::query()->create([
            'task_code' => 'HK-950003',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::INSPECTION,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::AWAITING_INSPECTION,
            'assigned_staff_id' => $fx['hkStaff']->id,
            'started_at' => now()->subHour(),
            'completed_at' => now()->subMinutes(5),
        ]);

        $completed = HousekeepingTask::query()->create([
            'task_code' => 'HK-950004',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::LOW,
            'status' => HousekeepingTaskStatus::COMPLETED,
            'completed_at' => now()->subDay(),
            'verified_at' => now()->subDay(),
        ]);

        // Unauthenticated rejected
        $this->postJson("/api/housekeeping-tasks/{$pending->id}/cancel", ['reason' => 'Wrong task'])
            ->assertUnauthorized();

        // Front desk cannot cancel
        Sanctum::actingAs($frontDesk);
        $this->postJson("/api/housekeeping-tasks/{$pending->id}/cancel", ['reason' => 'Not allowed'])
            ->assertForbidden();

        // Admin cannot cancel without reason (missing or whitespace-only)
        Sanctum::actingAs($admin);
        $this->postJson("/api/housekeeping-tasks/{$pending->id}/cancel", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->postJson("/api/housekeeping-tasks/{$pending->id}/cancel", ['reason' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        // Admin cancels Pending task with reason -> preserves original note & writes ActivityLog
        $this->postJson("/api/housekeeping-tasks/{$pending->id}/cancel", [
            'reason' => 'Created by mistake',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', HousekeepingTaskStatus::CANCELLED->value);

        $this->assertDatabaseHas('housekeeping_tasks', [
            'id' => $pending->id,
            'status' => HousekeepingTaskStatus::CANCELLED->value,
            'notes' => "Original cleaning note\nCancelled: Created by mistake",
            'deleted_at' => null,
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => HousekeepingTask::class,
            'subject_id' => $pending->id,
            'event' => 'cancelled',
            'causer_id' => $admin->id,
        ]);

        // Manager can cancel In Progress & Awaiting Inspection tasks
        Sanctum::actingAs($manager);
        $this->postJson("/api/housekeeping-tasks/{$inProgress->id}/cancel", [
            'reason' => 'Guest extended stay',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', HousekeepingTaskStatus::CANCELLED->value);

        $this->postJson("/api/housekeeping-tasks/{$awaiting->id}/cancel", [
            'reason' => 'Duplicate inspection task',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', HousekeepingTaskStatus::CANCELLED->value);

        // Cannot cancel already-cancelled or completed task
        $this->postJson("/api/housekeeping-tasks/{$pending->id}/cancel", ['reason' => 'Again'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->postJson("/api/housekeeping-tasks/{$completed->id}/cancel", ['reason' => 'Undo'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        // Unified PATCH /status endpoint with cancelled also requires reason
        $pendingForPatch = HousekeepingTask::query()->create([
            'task_code' => 'HK-950005',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::PENDING,
        ]);

        $this->patchJson("/api/housekeeping-tasks/{$pendingForPatch->id}/status", [
            'status' => HousekeepingTaskStatus::CANCELLED->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        // Cancelled tasks remain visible in Cancelled filter
        $this->getJson('/api/housekeeping-tasks?status=cancelled')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_restricted_soft_deletion_allows_only_admin_on_pending_tasks_and_preserves_audit_and_codes(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->manager()->create();
        $frontDesk = User::factory()->create();
        $fx = $this->seedFixture();

        $pending = HousekeepingTask::query()->create([
            'task_code' => 'HK-960001',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::HIGH,
            'status' => HousekeepingTaskStatus::PENDING,
        ]);

        $inProgress = HousekeepingTask::query()->create([
            'task_code' => 'HK-960002',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::ROOM_PREPARATION,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::IN_PROGRESS,
            'assigned_staff_id' => $fx['hkStaff']->id,
            'started_at' => now()->subMinutes(10),
        ]);

        $awaiting = HousekeepingTask::query()->create([
            'task_code' => 'HK-960003',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::INSPECTION,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::AWAITING_INSPECTION,
            'started_at' => now()->subHour(),
            'completed_at' => now()->subMinutes(5),
        ]);

        $completed = HousekeepingTask::query()->create([
            'task_code' => 'HK-960004',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::COMPLETED,
            'completed_at' => now()->subDay(),
            'verified_at' => now()->subDay(),
        ]);

        $cancelled = HousekeepingTask::query()->create([
            'task_code' => 'HK-960005',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::CANCELLED,
        ]);

        // Unauthenticated rejected
        $this->deleteJson("/api/housekeeping-tasks/{$pending->id}")->assertUnauthorized();

        // Front Desk and Manager CANNOT delete even Pending tasks
        Sanctum::actingAs($frontDesk);
        $this->deleteJson("/api/housekeeping-tasks/{$pending->id}")->assertForbidden();

        Sanctum::actingAs($manager);
        $this->deleteJson("/api/housekeeping-tasks/{$pending->id}")->assertForbidden();

        // Admin CANNOT delete non-pending tasks
        Sanctum::actingAs($admin);
        foreach ([$inProgress, $awaiting, $completed, $cancelled] as $nonPending) {
            $this->deleteJson("/api/housekeeping-tasks/{$nonPending->id}")
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['status']);
            $this->assertNotSoftDeleted('housekeeping_tasks', ['id' => $nonPending->id]);
        }

        // Admin deletes Pending task -> soft-deleted, excluded from index & KPI counts, audit logged
        $this->deleteJson("/api/housekeeping-tasks/{$pending->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Housekeeping task HK-960001 deleted successfully.');

        $this->assertSoftDeleted('housekeeping_tasks', ['id' => $pending->id]);

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => HousekeepingTask::class,
            'subject_id' => $pending->id,
            'event' => 'deleted',
            'causer_id' => $admin->id,
        ]);

        // Deleted task is excluded from active list and KPI summary counts
        $this->getJson('/api/housekeeping-tasks')
            ->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('summary.total', 4)
            ->assertJsonPath('summary.pending', 0)
            ->assertJsonPath('summary.unassigned_open', 1)
            ->assertJsonPath('summary.high_priority_open', 0);

        // Creating a new task after deletion does NOT collide on HK-960005 / soft-deleted codes
        $created = $this->postJson('/api/housekeeping-tasks', [
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING->value,
        ])->assertCreated();

        $this->assertSame('HK-960006', $created->json('data.task_code'));
    }
}
