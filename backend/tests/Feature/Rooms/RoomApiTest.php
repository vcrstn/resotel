<?php

namespace Tests\Feature\Rooms;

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
use App\Enums\UserRole;
use App\Models\Guest;
use App\Models\HousekeepingTask;
use App\Models\MaintenanceRequest;
use App\Models\Permission;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoomApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function createActiveRoomType(string $name = 'Deluxe Room', float $price = 3500.00): RoomType
    {
        return RoomType::query()->create([
            'name' => $name,
            'base_price' => $price,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);
    }

    public function test_unauthenticated_and_inactive_users_are_rejected_on_room_endpoints(): void
    {
        $roomType = $this->createActiveRoomType();
        $room = Room::query()->create([
            'room_type_id' => $roomType->id,
            'room_number' => '101',
            'floor' => 1,
            'status' => RoomStatus::AVAILABLE,
        ]);

        $this->getJson('/api/rooms')->assertUnauthorized();
        $this->postJson('/api/rooms', [])->assertUnauthorized();
        $this->getJson("/api/rooms/{$room->id}")->assertUnauthorized();
        $this->patchJson("/api/rooms/{$room->id}/status", ['status' => 'cleaning'])->assertUnauthorized();
        $this->getJson("/api/rooms/{$room->id}/status-logs")->assertUnauthorized();

        $inactiveManager = User::factory()->manager()->inactive()->create();
        $token = $inactiveManager->createToken('test-device')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/rooms')
            ->assertForbidden();
    }

    public function test_admin_and_manager_can_perform_full_room_crud_with_initial_status_log(): void
    {
        $manager = User::factory()->manager()->create();
        $deluxe = $this->createActiveRoomType('Deluxe Room', 3500);
        $suite = $this->createActiveRoomType('Executive Suite', 6000);

        Sanctum::actingAs($manager);

        $createResponse = $this->postJson('/api/rooms', [
            'room_type_id' => $deluxe->id,
            'room_number' => '304',
            'floor' => 3,
            'description' => 'Boulevard view deluxe room.',
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.room_number', '304')
            ->assertJsonPath('data.floor', 3)
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.room_type.name', 'Deluxe Room');

        $roomId = $createResponse->json('data.id');

        $this->assertDatabaseHas('room_status_logs', [
            'room_id' => $roomId,
            'from_status' => null,
            'to_status' => RoomStatus::AVAILABLE->value,
            'reason' => 'Room created',
            'changed_by' => $manager->id,
        ]);

        $this->getJson("/api/rooms/{$roomId}")
            ->assertOk()
            ->assertJsonPath('data.room_number', '304')
            ->assertJsonCount(1, 'data.status_logs');

        // Update room details and status via PATCH /api/rooms/{id}
        $this->patchJson("/api/rooms/{$roomId}", [
            'room_type_id' => $suite->id,
            'floor' => 5,
            'room_number' => '501',
            'status' => RoomStatus::MAINTENANCE->value,
            'status_reason' => 'Scheduled HVAC inspection',
        ])
            ->assertOk()
            ->assertJsonPath('data.room_number', '501')
            ->assertJsonPath('data.floor', 5)
            ->assertJsonPath('data.room_type.name', 'Executive Suite')
            ->assertJsonPath('data.status', 'maintenance');

        $this->assertDatabaseHas('room_status_logs', [
            'room_id' => $roomId,
            'from_status' => RoomStatus::AVAILABLE->value,
            'to_status' => RoomStatus::MAINTENANCE->value,
            'reason' => 'Scheduled HVAC inspection',
            'changed_by' => $manager->id,
        ]);

        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/rooms/{$roomId}")
            ->assertOk();

        $this->assertSoftDeleted('rooms', ['id' => $roomId]);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => Room::class,
            'subject_id' => $roomId,
            'event' => 'deleted',
            'causer_id' => $admin->id,
        ]);
    }

    public function test_front_desk_can_list_filter_view_and_perform_operational_status_updates_only(): void
    {
        $frontDesk = User::factory()->create();
        $deluxe = $this->createActiveRoomType('Deluxe Room', 3500);
        $superior = $this->createActiveRoomType('Superior Room', 4000);

        $room205 = Room::query()->create([
            'room_type_id' => $superior->id,
            'room_number' => '205',
            'floor' => 2,
            'status' => RoomStatus::AVAILABLE,
            'description' => 'Corner balcony room',
        ]);

        Room::query()->create([
            'room_type_id' => $deluxe->id,
            'room_number' => '308',
            'floor' => 3,
            'status' => RoomStatus::CLEANING,
            'description' => 'Connecting door option',
        ]);

        Sanctum::actingAs($frontDesk);

        // Filtering & pagination
        $this->getJson("/api/rooms?status=available&room_type_id={$superior->id}&floor=2&search=balcony&per_page=10")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $room205->id)
            ->assertJsonPath('meta.per_page', 10);

        // Front desk cannot create, edit details, or delete (rooms.manage)
        $this->postJson('/api/rooms', [
            'room_type_id' => $deluxe->id,
            'room_number' => '309',
            'floor' => 3,
        ])->assertForbidden();

        $this->patchJson("/api/rooms/{$room205->id}", ['description' => 'Updated'])
            ->assertForbidden();

        $this->deleteJson("/api/rooms/{$room205->id}")
            ->assertForbidden();

        // Front desk CAN update operational status available -> cleaning via dedicated endpoint
        $this->patchJson("/api/rooms/{$room205->id}/status", [
            'status' => RoomStatus::CLEANING->value,
            'reason' => 'Deep linen refresh requested',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'cleaning')
            ->assertJsonPath('status_log.from_status', 'available')
            ->assertJsonPath('status_log.to_status', 'cleaning')
            ->assertJsonPath('status_log.changed_by', $frontDesk->id);

        // Front desk CANNOT deactivate a room (requires rooms.manage)
        $this->patchJson("/api/rooms/{$room205->id}/status", [
            'status' => RoomStatus::INACTIVE->value,
            'reason' => 'Closing wing',
        ])->assertForbidden();

        $this->getJson("/api/rooms/{$room205->id}/status-logs")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.to_status', 'cleaning');
    }

    public function test_validation_rejects_duplicate_room_numbers_inactive_room_types_and_occupied_on_create(): void
    {
        $admin = User::factory()->admin()->create();
        $activeType = $this->createActiveRoomType('Standard Room', 2500);
        $inactiveType = RoomType::query()->create([
            'name' => 'Seasonal Villa',
            'base_price' => 15000,
            'max_occupancy' => 4,
            'bed_type' => '2 King Beds',
            'status' => RoomTypeStatus::INACTIVE,
        ]);

        Room::query()->create([
            'room_type_id' => $activeType->id,
            'room_number' => '101',
            'floor' => 1,
            'status' => RoomStatus::AVAILABLE,
        ]);

        Sanctum::actingAs($admin);

        // Duplicate room_number and disallowed initial 'occupied' status
        $this->postJson('/api/rooms', [
            'room_type_id' => $activeType->id,
            'room_number' => '101',
            'floor' => 1,
            'status' => RoomStatus::OCCUPIED->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_number', 'status']);

        // Inactive room type rejected on creation
        $this->postJson('/api/rooms', [
            'room_type_id' => $inactiveType->id,
            'room_number' => '508',
            'floor' => 5,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_type_id']);
    }

    public function test_manual_status_transitions_block_workflow_bypasses_and_enforce_d6_and_d10(): void
    {
        $manager = User::factory()->manager()->create();
        $frontDesk = User::factory()->create();
        $roomType = $this->createActiveRoomType();

        $availableRoom = Room::query()->create([
            'room_type_id' => $roomType->id,
            'room_number' => '201',
            'floor' => 2,
            'status' => RoomStatus::AVAILABLE,
        ]);

        $occupiedRoom = Room::query()->create([
            'room_type_id' => $roomType->id,
            'room_number' => '202',
            'floor' => 2,
            'status' => RoomStatus::OCCUPIED,
        ]);

        $cleaningRoom = Room::query()->create([
            'room_type_id' => $roomType->id,
            'room_number' => '203',
            'floor' => 2,
            'status' => RoomStatus::CLEANING,
        ]);

        $maintenanceRoom = Room::query()->create([
            'room_type_id' => $roomType->id,
            'room_number' => '204',
            'floor' => 2,
            'status' => RoomStatus::MAINTENANCE,
        ]);

        Sanctum::actingAs($manager);

        // Same-to-same transition rejected
        $this->patchJson("/api/rooms/{$availableRoom->id}/status", [
            'status' => RoomStatus::AVAILABLE->value,
        ])->assertUnprocessable();

        // Cannot manually set room to occupied
        $this->patchJson("/api/rooms/{$availableRoom->id}/status", [
            'status' => RoomStatus::OCCUPIED->value,
        ])->assertUnprocessable();

        // Cannot manually release an occupied room
        $this->patchJson("/api/rooms/{$occupiedRoom->id}/status", [
            'status' => RoomStatus::AVAILABLE->value,
            'reason' => 'Trying to bypass checkout',
        ])->assertUnprocessable();

        // D5-D6: Cannot manually mark cleaning room available while an open housekeeping task exists
        $hkTask = HousekeepingTask::query()->create([
            'task_code' => 'HK-000010',
            'room_id' => $cleaningRoom->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::HIGH,
            'status' => HousekeepingTaskStatus::IN_PROGRESS,
        ]);

        $this->patchJson("/api/rooms/{$cleaningRoom->id}/status", [
            'status' => RoomStatus::AVAILABLE->value,
            'reason' => 'Bypassing housekeeping',
        ])->assertUnprocessable();

        // Once no open housekeeping task exists, readiness confirmation requires reason & permission
        $hkTask->update([
            'status' => HousekeepingTaskStatus::COMPLETED,
            'completed_at' => now(),
            'verified_at' => now(),
        ]);

        $this->patchJson("/api/rooms/{$cleaningRoom->id}/status", [
            'status' => RoomStatus::AVAILABLE->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        // Dynamic RBAC check: revoking housekeeping.confirm_readiness blocks cleaning -> available
        $frontDeskRole = Role::query()->where('slug', UserRole::FRONT_DESK->value)->firstOrFail();
        $confirmPerm = Permission::query()->where('name', 'housekeeping.confirm_readiness')->firstOrFail();
        $frontDeskRole->permissions()->detach($confirmPerm->id);
        $frontDesk->flushPermissionCache();

        Sanctum::actingAs($frontDesk);
        $this->patchJson("/api/rooms/{$cleaningRoom->id}/status", [
            'status' => RoomStatus::AVAILABLE->value,
            'reason' => 'Inspected clean',
        ])->assertForbidden();

        // Open out-of-service maintenance request blocks manual exit from maintenance
        $mntReq = MaintenanceRequest::query()->create([
            'request_code' => 'MNT-000010',
            'location_type' => MaintenanceLocationType::GUEST_ROOM,
            'room_id' => $maintenanceRoom->id,
            'category' => MaintenanceCategory::PLUMBING,
            'description' => 'Leaking valve',
            'priority' => MaintenancePriority::HIGH,
            'status' => MaintenanceRequestStatus::IN_PROGRESS,
            'room_out_of_service' => true,
        ]);

        Sanctum::actingAs($manager);
        $this->patchJson("/api/rooms/{$maintenanceRoom->id}/status", [
            'status' => RoomStatus::CLEANING->value,
            'reason' => 'Bypassing open repair',
        ])->assertUnprocessable();

        // Close maintenance request; test D10 direct return to available
        $mntReq->update([
            'status' => MaintenanceRequestStatus::COMPLETED,
            'resolution_notes' => 'Replaced valve washer.',
            'completed_at' => now(),
            'verified_at' => now(),
        ]);

        // D10: Front Desk CANNOT move maintenance directly to available (lacks maintenance.verify_close)
        Sanctum::actingAs($frontDesk);
        $this->patchJson("/api/rooms/{$maintenanceRoom->id}/status", [
            'status' => RoomStatus::AVAILABLE->value,
            'reason' => 'Minor check only',
        ])->assertForbidden();

        // D10: Manager CAN move maintenance directly to available for minor repair with explicit reason
        Sanctum::actingAs($manager);
        $this->patchJson("/api/rooms/{$maintenanceRoom->id}/status", [
            'status' => RoomStatus::AVAILABLE->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->patchJson("/api/rooms/{$maintenanceRoom->id}/status", [
            'status' => RoomStatus::AVAILABLE->value,
            'reason' => 'Minor lock battery swap; room remained clean and ready',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('status_log.from_status', 'maintenance')
            ->assertJsonPath('status_log.to_status', 'available');
    }

    public function test_deletion_and_room_type_reassignment_are_blocked_for_rooms_with_active_bookings_or_work(): void
    {
        $admin = User::factory()->admin()->create();
        $deluxe = $this->createActiveRoomType('Deluxe Room', 3500);
        $suite = $this->createActiveRoomType('Suite Room', 6000);

        $room = Room::query()->create([
            'room_type_id' => $deluxe->id,
            'room_number' => '401',
            'floor' => 4,
            'status' => RoomStatus::AVAILABLE,
        ]);

        $guest = Guest::query()->create([
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'phone' => '+63 917 000 1111',
        ]);

        $reservation = Reservation::query()->create([
            'reservation_code' => 'RSV-2026-2001',
            'primary_guest_id' => $guest->id,
            'check_in_date' => '2026-12-20',
            'check_out_date' => '2026-12-22',
            'guests_count' => 2,
            'status' => ReservationStatus::CONFIRMED,
            'payment_status' => PaymentStatus::UNPAID,
            'total_amount' => 7000,
        ]);

        $resRoom = ReservationRoom::query()->create([
            'reservation_id' => $reservation->id,
            'room_type_id' => $deluxe->id,
            'room_id' => $room->id,
            'rate_per_night' => 3500,
            'subtotal' => 7000,
            'status' => ReservationRoomStatus::RESERVED,
        ]);

        Sanctum::actingAs($admin);

        // Blocked deletion & blocked room_type_id reassignment due to active reservation
        $this->deleteJson("/api/rooms/{$room->id}")->assertUnprocessable();
        $this->patchJson("/api/rooms/{$room->id}", ['room_type_id' => $suite->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['room_type_id']);

        // Cancel booking -> now blocked if open maintenance request exists
        $resRoom->update(['status' => ReservationRoomStatus::CANCELLED]);
        $mnt = MaintenanceRequest::query()->create([
            'request_code' => 'MNT-000020',
            'location_type' => MaintenanceLocationType::GUEST_ROOM,
            'room_id' => $room->id,
            'category' => MaintenanceCategory::GENERAL,
            'description' => 'Door hinge adjustment',
            'priority' => MaintenancePriority::LOW,
            'status' => MaintenanceRequestStatus::PENDING,
        ]);

        $this->deleteJson("/api/rooms/{$room->id}")->assertUnprocessable();

        // Cancel maintenance request -> deletion now succeeds
        $mnt->update(['status' => MaintenanceRequestStatus::CANCELLED]);
        $this->deleteJson("/api/rooms/{$room->id}")->assertOk();
        $this->assertSoftDeleted('rooms', ['id' => $room->id]);
    }

    public function test_index_returns_global_summary_counts_across_pagination_and_filters(): void
    {
        $frontDesk = User::factory()->create();
        $roomType = $this->createActiveRoomType();

        Sanctum::actingAs($frontDesk);

        // Empty database returns zeroed summary counts
        $this->getJson('/api/rooms')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('summary', [
                'total' => 0,
                'available' => 0,
                'occupied' => 0,
                'cleaning' => 0,
                'maintenance' => 0,
                'inactive' => 0,
            ]);

        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '101', 'floor' => 1, 'status' => RoomStatus::AVAILABLE]);
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '102', 'floor' => 1, 'status' => RoomStatus::AVAILABLE]);
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '201', 'floor' => 2, 'status' => RoomStatus::OCCUPIED]);
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '202', 'floor' => 2, 'status' => RoomStatus::CLEANING]);
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '301', 'floor' => 3, 'status' => RoomStatus::MAINTENANCE]);
        Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '302', 'floor' => 3, 'status' => RoomStatus::INACTIVE]);
        $archived = Room::query()->create(['room_type_id' => $roomType->id, 'room_number' => '303', 'floor' => 3, 'status' => RoomStatus::AVAILABLE]);
        $archived->delete();

        // Filter to available + floor=1 + per_page=1: summary stays global across all 6 non-deleted rooms
        $this->getJson('/api/rooms?status=available&floor=1&per_page=1&page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('summary', [
                'total' => 6,
                'available' => 2,
                'occupied' => 1,
                'cleaning' => 1,
                'maintenance' => 1,
                'inactive' => 1,
            ]);
    }
}
