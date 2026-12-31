<?php

namespace Tests\Feature\Maintenance;

use App\Enums\EmploymentStatus;
use App\Enums\HousekeepingPriority;
use App\Enums\HousekeepingTaskStatus;
use App\Enums\HousekeepingTaskType;
use App\Enums\MaintenanceCategory;
use App\Enums\MaintenanceLocationType;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceRequestStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationRoomStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Enums\StaffDepartment;
use App\Http\Resources\MaintenanceRequestResource;
use App\Models\Guest;
use App\Models\HousekeepingTask;
use App\Models\MaintenanceRequest;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Models\RoomType;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\HousekeepingService;
use App\Services\MaintenanceService;
use App\Services\RoomStatusService;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class MaintenanceWorkflowApiTest extends TestCase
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
     * @return array{roomType: RoomType, room: Room, maintStaff: StaffProfile, inactiveMaint: StaffProfile, hkStaff: StaffProfile}
     */
    private function seedFixture(): array
    {
        $roomType = RoomType::query()->create([
            'name' => 'Suite '.uniqid(),
            'base_price' => 6000.00,
            'max_occupancy' => 3,
            'bed_type' => '1 King Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $room = Room::query()->create([
            'room_type_id' => $roomType->id,
            'room_number' => '501',
            'floor' => 5,
            'status' => RoomStatus::AVAILABLE,
        ]);

        $maintStaff = StaffProfile::query()->create([
            'employee_number' => 'EMP-MNT-101',
            'first_name' => 'Marco',
            'last_name' => 'Villanueva',
            'department' => StaffDepartment::MAINTENANCE,
            'position' => 'Senior Technician',
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $inactiveMaint = StaffProfile::query()->create([
            'employee_number' => 'EMP-MNT-102',
            'first_name' => 'Lito',
            'last_name' => 'Ramos',
            'department' => StaffDepartment::MAINTENANCE,
            'position' => 'Electrician',
            'employment_status' => EmploymentStatus::ON_LEAVE,
        ]);

        $hkStaff = StaffProfile::query()->create([
            'employee_number' => 'EMP-HK-101',
            'first_name' => 'Ana',
            'last_name' => 'Lim',
            'department' => StaffDepartment::HOUSEKEEPING,
            'position' => 'Room Attendant',
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        return compact('roomType', 'room', 'maintStaff', 'inactiveMaint', 'hkStaff');
    }

    public function test_unauthenticated_and_unauthorized_requests_are_rejected_on_maintenance_endpoints(): void
    {
        $fx = $this->seedFixture();
        $req = MaintenanceRequest::query()->create([
            'request_code' => 'MNT-000001',
            'location_type' => MaintenanceLocationType::GUEST_ROOM,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::ELECTRICAL,
            'description' => 'Lamp flickering',
            'priority' => MaintenancePriority::NORMAL,
            'status' => MaintenanceRequestStatus::PENDING,
            'room_out_of_service' => false,
        ]);

        $this->getJson('/api/maintenance-requests')->assertUnauthorized();
        $this->postJson('/api/maintenance-requests', [])->assertUnauthorized();
        $this->postJson("/api/maintenance-requests/{$req->id}/assign", [])->assertUnauthorized();
        $this->postJson("/api/maintenance-requests/{$req->id}/verify-close", [])->assertUnauthorized();

        // Front Desk CAN view/create/start/report-completion, but CANNOT assign, verify-close, or cancel
        $frontDesk = User::factory()->create();
        Sanctum::actingAs($frontDesk);

        $this->getJson('/api/maintenance-requests')->assertOk();
        $this->postJson("/api/maintenance-requests/{$req->id}/assign", [
            'assigned_staff_id' => $fx['maintStaff']->id,
        ])->assertForbidden();
        $this->postJson("/api/maintenance-requests/{$req->id}/verify-close", [
            'verification_notes' => 'Trying to close without authority',
        ])->assertForbidden();
        $this->postJson("/api/maintenance-requests/{$req->id}/cancel", [
            'reason' => 'Not permitted',
        ])->assertForbidden();

        // Front Desk also cannot bypass verify_close via PATCH /status
        $this->patchJson("/api/maintenance-requests/{$req->id}/status", [
            'status' => MaintenanceRequestStatus::COMPLETED->value,
            'resolution_notes' => 'Bypass attempt',
        ])->assertForbidden();
    }

    public function test_guest_room_oos_maintenance_default_d10_workflow_moves_to_cleaning_and_creates_unassigned_task(): void
    {
        $frontDesk = User::factory()->create();
        $manager = User::factory()->manager()->create();
        $fx = $this->seedFixture();

        Sanctum::actingAs($frontDesk);

        // Location validation enforces guest_room vs common_area exclusively
        $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::GUEST_ROOM->value,
            'room_id' => $fx['room']->id,
            'common_location' => 'Lobby',
            'category' => MaintenanceCategory::AIR_CONDITIONING->value,
            'description' => 'Invalid both locations',
        ])->assertUnprocessable()->assertJsonValidationErrors(['common_location']);

        // 1) Front Desk logs OOS maintenance request on Room 501 -> room moves available -> maintenance
        $created = $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::GUEST_ROOM->value,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::AIR_CONDITIONING->value,
            'description' => 'AC compressor failure, room warm.',
            'priority' => MaintenancePriority::URGENT->value,
            'room_out_of_service' => true,
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.request_code', 'MNT-000001')
            ->assertJsonPath('data.status', MaintenanceRequestStatus::PENDING->value)
            ->assertJsonPath('data.reported_by', $frontDesk->id)
            ->assertJsonPath('data.room.status', RoomStatus::MAINTENANCE->value);

        $requestId = (int) $created->json('data.id');
        $this->assertSame(RoomStatus::MAINTENANCE, $fx['room']->fresh()->status);

        // Phase 2B manual room status override is blocked while OOS maintenance is open
        $this->patchJson("/api/rooms/{$fx['room']->id}/status", [
            'status' => RoomStatus::AVAILABLE->value,
            'reason' => 'Premature attempt',
        ])->assertUnprocessable();

        // Cannot start unassigned request
        $this->postJson("/api/maintenance-requests/{$requestId}/start", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['assigned_staff_id']);

        // 2) Manager assigns staff: reject housekeeping & on-leave maintenance staff
        Sanctum::actingAs($manager);
        $this->postJson("/api/maintenance-requests/{$requestId}/assign", [
            'assigned_staff_id' => $fx['hkStaff']->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['assigned_staff_id']);

        $this->postJson("/api/maintenance-requests/{$requestId}/assign", [
            'assigned_staff_id' => $fx['inactiveMaint']->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['assigned_staff_id']);

        $this->postJson("/api/maintenance-requests/{$requestId}/assign", [
            'assigned_staff_id' => $fx['maintStaff']->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.assigned_staff_id', $fx['maintStaff']->id)
            ->assertJsonPath('data.assigned_by', $manager->id);

        // 3) Start work -> in_progress
        $this->postJson("/api/maintenance-requests/{$requestId}/start", [])
            ->assertOk()
            ->assertJsonPath('data.status', MaintenanceRequestStatus::IN_PROGRESS->value);

        // 4) Report completion requires non-empty resolution_notes
        Sanctum::actingAs($frontDesk);
        $this->postJson("/api/maintenance-requests/{$requestId}/report-completion", [
            'resolution_notes' => '   ',
        ])->assertUnprocessable()->assertJsonValidationErrors(['resolution_notes']);

        $this->postJson("/api/maintenance-requests/{$requestId}/report-completion", [
            'resolution_notes' => 'Replaced AC capacitor and recharged refrigerant.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', MaintenanceRequestStatus::AWAITING_VERIFICATION->value)
            ->assertJsonPath('data.completed_by', $frontDesk->id);

        // Room stays in maintenance until Manager/Admin verifies and closes
        $this->assertSame(RoomStatus::MAINTENANCE, $fx['room']->fresh()->status);

        // 5) Manager verifies & closes (default D10 path: mark_room_available_directly = false)
        // -> Room transitions maintenance -> cleaning + unassigned post-repair HousekeepingTask auto-created
        Sanctum::actingAs($manager);
        $closed = $this->postJson("/api/maintenance-requests/{$requestId}/verify-close", [
            'verification_notes' => 'AC cooling tested at 20C for 30 minutes.',
        ]);

        $closed->assertOk()
            ->assertJsonPath('data.status', MaintenanceRequestStatus::COMPLETED->value)
            ->assertJsonPath('data.verified_by', $manager->id)
            ->assertJsonPath('data.room.status', RoomStatus::CLEANING->value)
            ->assertJsonPath('post_repair_task.task_type', HousekeepingTaskType::CLEANING->value)
            ->assertJsonPath('post_repair_task.status', HousekeepingTaskStatus::PENDING->value)
            ->assertJsonPath('post_repair_task.assigned_staff_id', null)
            ->assertJsonPath('post_repair_task.maintenance_request_id', $requestId);

        $this->assertSame(RoomStatus::CLEANING, $fx['room']->fresh()->status);

        // Completed request cannot be reopened
        $this->patchJson("/api/maintenance-requests/{$requestId}/status", [
            'status' => MaintenanceRequestStatus::IN_PROGRESS->value,
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);

        // Completing the auto-created post-repair cleaning task makes Room 501 available
        $postTaskId = (int) $closed->json('post_repair_task.id');
        $this->postJson("/api/housekeeping-tasks/{$postTaskId}/assign", ['assigned_staff_id' => $fx['hkStaff']->id])->assertOk();
        $this->postJson("/api/housekeeping-tasks/{$postTaskId}/start", [])->assertOk();
        $this->postJson("/api/housekeeping-tasks/{$postTaskId}/report-completion", ['completion_notes' => 'Post-repair wipe down done'])->assertOk();
        $this->postJson("/api/housekeeping-tasks/{$postTaskId}/confirm-readiness", ['verification_notes' => 'Room spotless'])
            ->assertOk()
            ->assertJsonPath('room_marked_available', true);

        $this->assertSame(RoomStatus::AVAILABLE, $fx['room']->fresh()->status);
    }

    public function test_d10_minor_repair_direct_available_multiple_oos_and_occupied_room_protections(): void
    {
        $manager = User::factory()->manager()->create();
        $fx = $this->seedFixture();

        Sanctum::actingAs($manager);

        // 1) Two concurrent OOS maintenance requests on Room 501
        $r1 = $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::GUEST_ROOM->value,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::ELECTRICAL->value,
            'description' => 'Loose outlet cover',
            'room_out_of_service' => true,
            'assigned_staff_id' => $fx['maintStaff']->id,
        ])->assertCreated()->json('data.id');

        $r2 = $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::GUEST_ROOM->value,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::FURNITURE->value,
            'description' => 'Wobbly chair screw',
            'room_out_of_service' => true,
            'assigned_staff_id' => $fx['maintStaff']->id,
        ])->assertCreated()->json('data.id');

        // Start & report completion on both
        foreach ([$r1, $r2] as $id) {
            $this->postJson("/api/maintenance-requests/{$id}/start", [])->assertOk();
            $this->postJson("/api/maintenance-requests/{$id}/report-completion", [
                'resolution_notes' => 'Tightened and tested.',
            ])->assertOk();
        }

        // Closing r1 while r2 is STILL open keeps Room 501 in maintenance!
        $this->postJson("/api/maintenance-requests/{$r1}/verify-close", [
            'verification_notes' => 'Outlet secured, no dust.',
            'mark_room_available_directly' => true,
        ])
            ->assertOk()
            ->assertJsonPath('post_repair_task', null);

        $this->assertSame(RoomStatus::MAINTENANCE, $fx['room']->fresh()->status);

        // Direct return to available requires verification_notes
        $this->postJson("/api/maintenance-requests/{$r2}/verify-close", [
            'mark_room_available_directly' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['verification_notes']);

        // If an open housekeeping task exists on Room 501, direct return to available is rejected
        $blockingHk = HousekeepingTask::query()->create([
            'task_code' => 'HK-770001',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::PENDING,
        ]);

        $this->postJson("/api/maintenance-requests/{$r2}/verify-close", [
            'verification_notes' => 'No repair mess.',
            'mark_room_available_directly' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['mark_room_available_directly']);

        $blockingHk->update(['status' => HousekeepingTaskStatus::CANCELLED]);

        // Now closing r2 with mark_room_available_directly = true transitions Room 501 directly to available (no post-repair task)
        $this->postJson("/api/maintenance-requests/{$r2}/verify-close", [
            'verification_notes' => 'Minor screw tightening only, no cleaning required.',
            'mark_room_available_directly' => true,
        ])
            ->assertOk()
            ->assertJsonPath('post_repair_task', null)
            ->assertJsonPath('data.room.status', RoomStatus::AVAILABLE->value);

        $this->assertSame(RoomStatus::AVAILABLE, $fx['room']->fresh()->status);

        // 2) Occupied room: cannot log room_out_of_service = true, and closing non-OOS request NEVER flips occupied -> available
        $fx['room']->update(['status' => RoomStatus::OCCUPIED]);

        $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::GUEST_ROOM->value,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::GENERAL->value,
            'description' => 'Major plumbing',
            'room_out_of_service' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['room_out_of_service']);

        $minorInOccupied = $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::GUEST_ROOM->value,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::GENERAL->value,
            'description' => 'Replace TV remote batteries',
            'room_out_of_service' => false,
            'assigned_staff_id' => $fx['maintStaff']->id,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/maintenance-requests/{$minorInOccupied}/start", [])->assertOk();
        $this->postJson("/api/maintenance-requests/{$minorInOccupied}/report-completion", [
            'resolution_notes' => 'Replaced AA batteries.',
        ])->assertOk();

        // Attempting mark_room_available_directly on occupied room is rejected
        $this->postJson("/api/maintenance-requests/{$minorInOccupied}/verify-close", [
            'verification_notes' => 'Done',
            'mark_room_available_directly' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['mark_room_available_directly']);

        // Normal closure keeps room occupied
        $this->postJson("/api/maintenance-requests/{$minorInOccupied}/verify-close", [
            'verification_notes' => 'Confirmed working with guest.',
        ])->assertOk();

        $this->assertSame(RoomStatus::OCCUPIED, $fx['room']->fresh()->status);

        // 3) Common area request works cleanly without affecting any room
        $common = $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::COMMON_AREA->value,
            'common_location' => '3rd Floor Corridor',
            'category' => MaintenanceCategory::ELECTRICAL->value,
            'description' => 'Hallway sconce bulb burned out',
            'assigned_staff_id' => $fx['maintStaff']->id,
        ])->assertCreated();

        $commonId = (int) $common->json('data.id');
        $this->postJson("/api/maintenance-requests/{$commonId}/start", [])->assertOk();
        $this->postJson("/api/maintenance-requests/{$commonId}/report-completion", ['resolution_notes' => 'LED bulb replaced'])->assertOk();
        $this->postJson("/api/maintenance-requests/{$commonId}/verify-close", ['verification_notes' => 'Hallway lit'])
            ->assertOk()
            ->assertJsonPath('data.status', MaintenanceRequestStatus::COMPLETED->value);
    }

    public function test_maintenance_request_code_collision_retries_safely_and_handles_exhaustion_and_unrelated_errors(): void
    {
        $manager = User::factory()->manager()->create();
        $fx = $this->seedFixture();

        // Seed MNT-000001
        MaintenanceRequest::query()->create([
            'request_code' => 'MNT-000001',
            'location_type' => MaintenanceLocationType::COMMON_AREA,
            'common_location' => 'Lobby',
            'category' => MaintenanceCategory::GENERAL,
            'description' => 'Seeded request',
            'priority' => MaintenancePriority::NORMAL,
            'status' => MaintenanceRequestStatus::PENDING,
        ]);

        // 1) Retry recovers on attempt 2 -> MNT-000002
        $retryingService = new class(app(RoomStatusService::class), app(HousekeepingService::class)) extends MaintenanceService
        {
            public int $attempts = 0;

            protected function generateNextRequestCode(int $minSequence = 0): string
            {
                $this->attempts++;
                if ($this->attempts === 1) {
                    return 'MNT-000001';
                }

                return parent::generateNextRequestCode($minSequence);
            }
        };

        $created = $retryingService->createRequest([
            'location_type' => MaintenanceLocationType::COMMON_AREA->value,
            'common_location' => 'Pool Deck',
            'category' => MaintenanceCategory::PLUMBING->value,
            'description' => 'Shower valve loose',
        ], $manager);

        $this->assertSame(2, $retryingService->attempts);
        $this->assertSame('MNT-000002', $created->request_code);

        // 2) Exhaustion throws controlled RuntimeException
        $exhaustingService = new class(app(RoomStatusService::class), app(HousekeepingService::class)) extends MaintenanceService
        {
            public int $attempts = 0;

            protected function generateNextRequestCode(int $minSequence = 0): string
            {
                $this->attempts++;

                return 'MNT-000001';
            }
        };

        try {
            $exhaustingService->createRequest([
                'location_type' => MaintenanceLocationType::COMMON_AREA->value,
                'common_location' => 'Gym',
                'category' => MaintenanceCategory::GENERAL->value,
                'description' => 'Treadmill belt',
            ], $manager);
            $this->fail('Expected RuntimeException on request_code retry exhaustion.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Unable to generate a unique maintenance request code', $e->getMessage());
            $this->assertSame(10, $exhaustingService->attempts);
            $this->assertInstanceOf(QueryException::class, $e->getPrevious());
        }

        // 3) Unrelated QueryException (invalid FK) is NOT retried
        $unrelatedService = new class(app(RoomStatusService::class), app(HousekeepingService::class)) extends MaintenanceService
        {
            public int $attempts = 0;

            protected function generateNextRequestCode(int $minSequence = 0): string
            {
                $this->attempts++;

                return parent::generateNextRequestCode($minSequence);
            }
        };

        MaintenanceRequest::creating(static function (MaintenanceRequest $req): void {
            $req->reported_by = 999999;
        });

        try {
            $unrelatedService->createRequest([
                'location_type' => MaintenanceLocationType::COMMON_AREA->value,
                'common_location' => 'Roof',
                'category' => MaintenanceCategory::GENERAL->value,
                'description' => 'Drain check',
            ], $manager);
            $this->fail('Expected QueryException for invalid reported_by FK.');
        } catch (QueryException) {
            $this->assertSame(1, $unrelatedService->attempts);
        } finally {
            MaintenanceRequest::flushEventListeners();
        }
    }

    public function test_cancelling_oos_maintenance_enforces_room_readiness_and_history_safeguards(): void
    {
        $manager = User::factory()->manager()->create();
        $fx = $this->seedFixture();

        Sanctum::actingAs($manager);

        // 1) Pending OOS request logged on an AVAILABLE room -> cancelling while pending restores maintenance -> available
        $fx['room']->update(['status' => RoomStatus::AVAILABLE]);
        $reqFromAvailable = $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::GUEST_ROOM->value,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::ELECTRICAL->value,
            'description' => 'False alarm outlet check',
            'room_out_of_service' => true,
        ])->assertCreated()->json('data.id');

        $this->assertSame(RoomStatus::MAINTENANCE, $fx['room']->fresh()->status);

        // Insert an unrelated later RoomStatusLog to verify cancelRequest inspects this request's own source log
        RoomStatusLog::query()->create([
            'room_id' => $fx['room']->id,
            'from_status' => RoomStatus::CLEANING,
            'to_status' => RoomStatus::MAINTENANCE,
            'reason' => 'Unrelated audit note',
            'changed_by' => $manager->id,
        ]);

        $this->postJson("/api/maintenance-requests/{$reqFromAvailable}/cancel", [
            'reason' => 'Logged in error before work began',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', MaintenanceRequestStatus::CANCELLED->value)
            ->assertJsonPath('data.room.status', RoomStatus::AVAILABLE->value);

        $this->assertSame(RoomStatus::AVAILABLE, $fx['room']->fresh()->status);

        // 2) Pending OOS request logged on a CLEANING room (even with zero open HK tasks) -> cancel MUST restore cleaning, NOT available
        $fx['room']->update(['status' => RoomStatus::CLEANING]);
        $reqFromCleaning = $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::GUEST_ROOM->value,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::PLUMBING->value,
            'description' => 'Sink check while cleaning',
            'room_out_of_service' => true,
        ])->assertCreated()->json('data.id');

        $this->assertSame(RoomStatus::MAINTENANCE, $fx['room']->fresh()->status);

        $this->postJson("/api/maintenance-requests/{$reqFromCleaning}/cancel", [
            'reason' => 'Not needed',
        ])
            ->assertOk()
            ->assertJsonPath('data.room.status', RoomStatus::CLEANING->value);

        $this->assertSame(RoomStatus::CLEANING, $fx['room']->fresh()->status);

        // 3) OOS request logged on AVAILABLE room, progressed to IN_PROGRESS, then cancelled -> MUST move to cleaning
        $fx['room']->update(['status' => RoomStatus::AVAILABLE]);
        $reqInProgress = $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::GUEST_ROOM->value,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::AIR_CONDITIONING->value,
            'description' => 'AC filter housing opened',
            'room_out_of_service' => true,
            'assigned_staff_id' => $fx['maintStaff']->id,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/maintenance-requests/{$reqInProgress}/start", [])->assertOk();

        $this->postJson("/api/maintenance-requests/{$reqInProgress}/cancel", [
            'reason' => 'Deferred to external vendor',
        ])
            ->assertOk()
            ->assertJsonPath('data.room.status', RoomStatus::CLEANING->value);

        $this->assertSame(RoomStatus::CLEANING, $fx['room']->fresh()->status);

        // 4) OOS request logged on AVAILABLE room, progressed to AWAITING_VERIFICATION, then cancelled -> MUST move to cleaning
        $fx['room']->update(['status' => RoomStatus::AVAILABLE]);
        $reqAwaiting = $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::GUEST_ROOM->value,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::FURNITURE->value,
            'description' => 'Headboard bracket refitted',
            'room_out_of_service' => true,
            'assigned_staff_id' => $fx['maintStaff']->id,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/maintenance-requests/{$reqAwaiting}/start", [])->assertOk();
        $this->postJson("/api/maintenance-requests/{$reqAwaiting}/report-completion", [
            'resolution_notes' => 'Tightened bracket.',
        ])->assertOk();

        $this->postJson("/api/maintenance-requests/{$reqAwaiting}/cancel", [
            'reason' => 'Replaced by full renovation ticket',
        ])
            ->assertOk()
            ->assertJsonPath('data.room.status', RoomStatus::CLEANING->value);

        $this->assertSame(RoomStatus::CLEANING, $fx['room']->fresh()->status);

        // 5) Open housekeeping task & another open OOS maintenance request safeguards remain intact
        $fx['room']->update(['status' => RoomStatus::AVAILABLE]);
        $reqWithHk = $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::GUEST_ROOM->value,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::GENERAL->value,
            'description' => 'Check curtain rail',
            'room_out_of_service' => true,
        ])->assertCreated()->json('data.id');

        $openHk = HousekeepingTask::query()->create([
            'task_code' => 'HK-660001',
            'room_id' => $fx['room']->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::PENDING,
        ]);

        $this->postJson("/api/maintenance-requests/{$reqWithHk}/cancel", [
            'reason' => 'Duplicate report',
        ])
            ->assertOk()
            ->assertJsonPath('data.room.status', RoomStatus::CLEANING->value);

        $openHk->update(['status' => HousekeepingTaskStatus::CANCELLED]);

        // Active checked-in stay safeguard: cancelling OOS request never marks a room with an active checked-in stay available
        $fx['room']->update(['status' => RoomStatus::AVAILABLE]);
        $reqOccupied = $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::GUEST_ROOM->value,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::GENERAL->value,
            'description' => 'Door latch inspection',
            'room_out_of_service' => true,
        ])->assertCreated()->json('data.id');

        $guest = Guest::query()->create([
            'first_name' => 'Test',
            'last_name' => 'Occupant',
            'email' => 'occupant.'.uniqid().'@example.com',
            'phone' => '+63 917 555 8888',
        ]);
        $res = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-8801',
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 1,
            'status' => ReservationStatus::CHECKED_IN,
            'payment_status' => PaymentStatus::PAID,
            'total_amount' => 12000.00,
        ]);
        ReservationRoom::query()->create([
            'reservation_id' => $res->id,
            'room_type_id' => $fx['roomType']->id,
            'room_id' => $fx['room']->id,
            'rate_per_night' => 6000.00,
            'subtotal' => 12000.00,
            'status' => ReservationRoomStatus::CHECKED_IN,
            'checked_in_at' => now(),
        ]);

        $this->postJson("/api/maintenance-requests/{$reqOccupied}/cancel", [
            'reason' => 'Cancel while checked-in stay exists',
        ])
            ->assertOk()
            ->assertJsonPath('data.room.status', RoomStatus::MAINTENANCE->value);

        $this->assertSame(RoomStatus::MAINTENANCE, $fx['room']->fresh()->status);
    }

    public function test_index_returns_global_summary_across_pagination_and_filters_and_serializes_room_type_conditionally(): void
    {
        $frontDesk = User::factory()->create();
        $fx = $this->seedFixture();

        $deluxeType = RoomType::query()->create([
            'name' => 'Deluxe Twin '.uniqid(),
            'base_price' => 4200.00,
            'max_occupancy' => 2,
            'bed_type' => '2 Twin Beds',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $room2 = Room::query()->create([
            'room_type_id' => $deluxeType->id,
            'room_number' => '502',
            'floor' => 5,
            'status' => RoomStatus::MAINTENANCE,
        ]);

        Sanctum::actingAs($frontDesk);

        // Empty table returns zeroed summary
        $this->getJson('/api/maintenance-requests')
            ->assertOk()
            ->assertJsonPath('summary', [
                'total' => 0,
                'pending' => 0,
                'in_progress' => 0,
                'awaiting_verification' => 0,
                'completed' => 0,
                'cancelled' => 0,
                'unassigned_open' => 0,
                'urgent_open' => 0,
                'out_of_service_open' => 0,
            ]);

        // Seed 6 requests spanning all 5 statuses, guest_room + common_area, urgent, OOS, and unassigned edge cases
        $pendingOosUrgent = MaintenanceRequest::query()->create([
            'request_code' => 'MNT-900001',
            'location_type' => MaintenanceLocationType::GUEST_ROOM,
            'room_id' => $room2->id,
            'category' => MaintenanceCategory::AIR_CONDITIONING,
            'description' => 'AC compressor failure',
            'priority' => MaintenancePriority::URGENT,
            'status' => MaintenanceRequestStatus::PENDING,
            'room_out_of_service' => true,
            'assigned_staff_id' => null,
            'reported_by' => $frontDesk->id,
            'reported_at' => now(),
        ]);

        $commonInProgress = MaintenanceRequest::query()->create([
            'request_code' => 'MNT-900002',
            'location_type' => MaintenanceLocationType::COMMON_AREA,
            'room_id' => null,
            'common_location' => 'Main Lobby',
            'category' => MaintenanceCategory::ELECTRICAL,
            'description' => 'Chandelier dimmer trip',
            'priority' => MaintenancePriority::HIGH,
            'status' => MaintenanceRequestStatus::IN_PROGRESS,
            'room_out_of_service' => false,
            'assigned_staff_id' => $fx['maintStaff']->id,
            'reported_by' => $frontDesk->id,
            'reported_at' => now()->subHour(),
            'started_at' => now()->subMinutes(30),
        ]);

        MaintenanceRequest::query()->create([
            'request_code' => 'MNT-900003',
            'location_type' => MaintenanceLocationType::GUEST_ROOM,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::PLUMBING,
            'description' => 'Shower valve leak',
            'priority' => MaintenancePriority::URGENT,
            'status' => MaintenanceRequestStatus::AWAITING_VERIFICATION,
            'room_out_of_service' => true,
            'assigned_staff_id' => null,
            'reported_by' => $frontDesk->id,
            'reported_at' => now()->subHours(2),
            'completed_at' => now()->subMinutes(10),
            'resolution_notes' => 'Replaced valve cartridge',
        ]);

        // Closed / cancelled urgent + OOS + unassigned requests must NOT increment *_open counters
        MaintenanceRequest::query()->create([
            'request_code' => 'MNT-900004',
            'location_type' => MaintenanceLocationType::GUEST_ROOM,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::FURNITURE,
            'description' => 'Broken desk leg',
            'priority' => MaintenancePriority::URGENT,
            'status' => MaintenanceRequestStatus::COMPLETED,
            'room_out_of_service' => true,
            'assigned_staff_id' => null,
            'reported_by' => $frontDesk->id,
            'reported_at' => now()->subDay(),
            'completed_at' => now()->subHours(12),
            'verified_at' => now()->subHours(10),
            'resolution_notes' => 'Replaced leg assembly',
        ]);

        MaintenanceRequest::query()->create([
            'request_code' => 'MNT-900005',
            'location_type' => MaintenanceLocationType::GUEST_ROOM,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::GENERAL,
            'description' => 'Duplicate ticket',
            'priority' => MaintenancePriority::URGENT,
            'status' => MaintenanceRequestStatus::CANCELLED,
            'room_out_of_service' => true,
            'assigned_staff_id' => null,
            'reported_by' => $frontDesk->id,
            'reported_at' => now()->subDays(2),
        ]);

        MaintenanceRequest::query()->create([
            'request_code' => 'MNT-900006',
            'location_type' => MaintenanceLocationType::GUEST_ROOM,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::OTHER,
            'description' => 'Touch up paint',
            'priority' => MaintenancePriority::LOW,
            'status' => MaintenanceRequestStatus::PENDING,
            'room_out_of_service' => false,
            'assigned_staff_id' => $fx['maintStaff']->id,
            'reported_by' => $frontDesk->id,
            'reported_at' => now()->subDays(3),
        ]);

        $expectedSummary = [
            'total' => 6,
            'pending' => 2,
            'in_progress' => 1,
            'awaiting_verification' => 1,
            'completed' => 1,
            'cancelled' => 1,
            'unassigned_open' => 2,
            'urgent_open' => 2,
            'out_of_service_open' => 2,
        ];

        // Page 1 & Page 2 preserve identical global summary and include room.room_type on guest rooms
        $page1 = $this->getJson('/api/maintenance-requests?per_page=2&page=1')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 6)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('summary', $expectedSummary);

        $this->assertSame('MNT-900001', $page1->json('data.0.request_code'));
        $this->assertSame($deluxeType->id, $page1->json('data.0.room.room_type.id'));
        $this->assertSame($deluxeType->name, $page1->json('data.0.room.room_type.name'));
        // Common area has null room
        $this->assertSame('MNT-900002', $page1->json('data.1.request_code'));
        $this->assertNull($page1->json('data.1.room'));

        $this->getJson('/api/maintenance-requests?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('summary', $expectedSummary);

        // Filters narrow data/meta while preserving global summary
        $this->getJson('/api/maintenance-requests?status=pending&room_out_of_service=true&search=MNT-900001')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.request_code', 'MNT-900001')
            ->assertJsonPath('summary', $expectedSummary);

        $this->getJson('/api/maintenance-requests?location_type=common_area')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $commonInProgress->id)
            ->assertJsonPath('summary', $expectedSummary);

        // Show endpoint eager-loads room.roomType
        $this->getJson("/api/maintenance-requests/{$pendingOosUrgent->id}")
            ->assertOk()
            ->assertJsonPath('data.room.room_type.id', $deluxeType->id)
            ->assertJsonPath('data.room.room_type.name', $deluxeType->name);

        // Backward compatibility: when room is loaded WITHOUT roomType, room_type key is cleanly omitted
        $reqWithoutRoomType = MaintenanceRequest::query()->with('room')->findOrFail($pendingOosUrgent->id);
        $serialized = (new MaintenanceRequestResource($reqWithoutRoomType))->resolve();
        $this->assertArrayHasKey('room', $serialized);
        $this->assertArrayNotHasKey('room_type', $serialized['room']);
    }

    public function test_search_filters_date_range_and_combined_queries_work_accurately(): void
    {
        $manager = User::factory()->manager()->create();
        $fx = $this->seedFixture();

        $tech2 = StaffProfile::query()->create([
            'employee_number' => 'EMP-MNT-103',
            'first_name' => 'Julio',
            'last_name' => 'Bautista',
            'department' => StaffDepartment::MAINTENANCE,
            'position' => 'Plumber',
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $room2 = Room::query()->create([
            'room_type_id' => $fx['roomType']->id,
            'room_number' => '509',
            'floor' => 5,
            'status' => RoomStatus::AVAILABLE,
        ]);

        MaintenanceRequest::query()->create([
            'request_code' => 'MNT-QA-1001',
            'location_type' => MaintenanceLocationType::GUEST_ROOM,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::AIR_CONDITIONING,
            'description' => 'Compressor noise in bedroom',
            'priority' => MaintenancePriority::URGENT,
            'status' => MaintenanceRequestStatus::PENDING,
            'room_out_of_service' => true,
            'assigned_staff_id' => $fx['maintStaff']->id,
            'reported_by' => $manager->id,
            'reported_at' => Carbon::create(2026, 12, 20, 10, 0, 0, 'Asia/Manila'),
        ]);

        MaintenanceRequest::query()->create([
            'request_code' => 'MNT-QA-1002',
            'location_type' => MaintenanceLocationType::GUEST_ROOM,
            'room_id' => $room2->id,
            'category' => MaintenanceCategory::PLUMBING,
            'description' => 'Sink trap leak',
            'priority' => MaintenancePriority::HIGH,
            'status' => MaintenanceRequestStatus::IN_PROGRESS,
            'room_out_of_service' => false,
            'assigned_staff_id' => $tech2->id,
            'reported_by' => $manager->id,
            'reported_at' => Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Manila'),
            'started_at' => Carbon::create(2026, 12, 10, 11, 0, 0, 'Asia/Manila'),
        ]);

        MaintenanceRequest::query()->create([
            'request_code' => 'MNT-QA-1003',
            'location_type' => MaintenanceLocationType::COMMON_AREA,
            'common_location' => 'Pool Deck',
            'category' => MaintenanceCategory::ELECTRICAL,
            'description' => 'Underwater pool lamp dim',
            'priority' => MaintenancePriority::LOW,
            'status' => MaintenanceRequestStatus::PENDING,
            'room_out_of_service' => false,
            'assigned_staff_id' => null,
            'reported_by' => $manager->id,
            'reported_at' => Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Manila'),
        ]);

        Sanctum::actingAs($manager);

        // Search by code, room number, description, common location, staff name & employee number
        $this->getJson('/api/maintenance-requests?search=MNT-QA-1002')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.request_code', 'MNT-QA-1002');
        $this->getJson('/api/maintenance-requests?search=509')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.request_code', 'MNT-QA-1002');
        $this->getJson('/api/maintenance-requests?search=Compressor')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.request_code', 'MNT-QA-1001');
        $this->getJson('/api/maintenance-requests?search=Pool+Deck')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.request_code', 'MNT-QA-1003');
        $this->getJson('/api/maintenance-requests?search=Bautista')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.request_code', 'MNT-QA-1002');
        $this->getJson('/api/maintenance-requests?search=EMP-MNT-101')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.request_code', 'MNT-QA-1001');

        // Priority, category, room, assigned staff, unassigned, and OOS filters
        $this->getJson('/api/maintenance-requests?priority=urgent')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.request_code', 'MNT-QA-1001');
        $this->getJson('/api/maintenance-requests?category=plumbing')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.request_code', 'MNT-QA-1002');
        $this->getJson("/api/maintenance-requests?room_id={$room2->id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.request_code', 'MNT-QA-1002');
        $this->getJson("/api/maintenance-requests?assigned_staff_id={$tech2->id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.request_code', 'MNT-QA-1002');
        $this->getJson('/api/maintenance-requests?assigned_staff_id=unassigned')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.request_code', 'MNT-QA-1003');
        $this->getJson('/api/maintenance-requests?room_out_of_service=false')
            ->assertOk()->assertJsonCount(2, 'data');

        // Date range filter (inclusive) & validation
        $this->getJson('/api/maintenance-requests?reported_from=2026-12-12&reported_to=2026-12-18')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.request_code', 'MNT-QA-1003');
        $this->getJson('/api/maintenance-requests?reported_from=invalid-date')
            ->assertUnprocessable()->assertJsonValidationErrors(['reported_from']);

        // Combined filter
        $this->getJson('/api/maintenance-requests?status=pending&location_type=guest_room&priority=urgent&room_out_of_service=true')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.request_code', 'MNT-QA-1001');
    }

    public function test_invalid_status_transitions_inactive_room_and_unsupported_edit_delete_routes(): void
    {
        $admin = User::factory()->admin()->create();
        $frontDesk = User::factory()->create();
        $fx = $this->seedFixture();

        // Inactive room rejects maintenance request creation
        $inactiveRoom = Room::query()->create([
            'room_type_id' => $fx['roomType']->id,
            'room_number' => '599',
            'floor' => 5,
            'status' => RoomStatus::INACTIVE,
        ]);

        Sanctum::actingAs($admin);

        $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::GUEST_ROOM->value,
            'room_id' => $inactiveRoom->id,
            'category' => MaintenanceCategory::GENERAL->value,
            'description' => 'Should fail on inactive room',
        ])->assertUnprocessable()->assertJsonValidationErrors(['room_id']);

        // Create pending request
        $reqId = (int) $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::GUEST_ROOM->value,
            'room_id' => $fx['room']->id,
            'category' => MaintenanceCategory::PLUMBING->value,
            'description' => 'Faucet drip',
            'assigned_staff_id' => $fx['maintStaff']->id,
        ])->assertCreated()->json('data.id');

        // Front Desk cannot pass assigned_staff_id during creation (403)
        Sanctum::actingAs($frontDesk);
        $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::COMMON_AREA->value,
            'common_location' => 'Lobby',
            'category' => MaintenanceCategory::GENERAL->value,
            'description' => 'Unauthorized assign on create',
            'assigned_staff_id' => $fx['maintStaff']->id,
        ])->assertForbidden();

        // Front Desk cannot cancel via PATCH /status
        $this->patchJson("/api/maintenance-requests/{$reqId}/status", [
            'status' => MaintenanceRequestStatus::CANCELLED->value,
        ])->assertForbidden();

        Sanctum::actingAs($admin);

        // Invalid jumps from pending
        $this->postJson("/api/maintenance-requests/{$reqId}/report-completion", [
            'resolution_notes' => 'Skipped start',
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);

        $this->postJson("/api/maintenance-requests/{$reqId}/verify-close", [
            'resolution_notes' => 'Skipped workflow',
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);

        $this->patchJson("/api/maintenance-requests/{$reqId}/status", [
            'status' => MaintenanceRequestStatus::PENDING->value,
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);

        // Progress to in_progress -> invalid jump directly to completed
        $this->postJson("/api/maintenance-requests/{$reqId}/start", [])->assertOk();
        $this->patchJson("/api/maintenance-requests/{$reqId}/status", [
            'status' => MaintenanceRequestStatus::COMPLETED->value,
            'resolution_notes' => 'Bypass awaiting verification',
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);

        // Progress to awaiting_verification -> invalid revert to in_progress / start
        $this->postJson("/api/maintenance-requests/{$reqId}/report-completion", [
            'resolution_notes' => 'Tightened washer',
        ])->assertOk();
        $this->postJson("/api/maintenance-requests/{$reqId}/start", [])
            ->assertUnprocessable()->assertJsonValidationErrors(['status']);

        // Cancel -> terminal state cannot be cancelled again or reassigned or restarted
        $this->postJson("/api/maintenance-requests/{$reqId}/cancel", ['reason' => 'Duplicate'])
            ->assertOk()
            ->assertJsonPath('data.status', MaintenanceRequestStatus::CANCELLED->value);
        $this->postJson("/api/maintenance-requests/{$reqId}/cancel", ['reason' => 'Again'])
            ->assertUnprocessable()->assertJsonValidationErrors(['status']);
        $this->postJson("/api/maintenance-requests/{$reqId}/assign", ['assigned_staff_id' => $fx['maintStaff']->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['request']);

        // Confirm unsupported generic edit / delete routes are not exposed
        $this->putJson("/api/maintenance-requests/{$reqId}", ['description' => 'Edit'])->assertStatus(405);
        $this->deleteJson("/api/maintenance-requests/{$reqId}")->assertStatus(405);
    }
}
