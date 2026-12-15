<?php

namespace Tests\Feature\RoomTypes;

use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoomTypeApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_admin_and_manager_can_perform_full_room_type_crud(): void
    {
        $manager = User::factory()->manager()->create();
        Sanctum::actingAs($manager);

        $createResponse = $this->postJson('/api/room-types', [
            'name' => 'Deluxe Room',
            'description' => 'Spacious room with city views.',
            'base_price' => 3500.50,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.name', 'Deluxe Room')
            ->assertJsonPath('data.base_price', 3500.5)
            ->assertJsonPath('data.max_occupancy', 2)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.rooms_count', 0);

        $roomTypeId = $createResponse->json('data.id');

        $this->getJson("/api/room-types/{$roomTypeId}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Deluxe Room');

        $this->patchJson("/api/room-types/{$roomTypeId}", [
            'base_price' => 3800,
            'status' => RoomTypeStatus::INACTIVE->value,
        ])
            ->assertOk()
            ->assertJsonPath('data.base_price', 3800)
            ->assertJsonPath('data.status', 'inactive');

        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/room-types/{$roomTypeId}")
            ->assertOk();

        $this->assertSoftDeleted('room_types', ['id' => $roomTypeId]);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => RoomType::class,
            'subject_id' => $roomTypeId,
            'event' => 'deleted',
            'causer_id' => $admin->id,
        ]);
    }

    public function test_front_desk_can_list_filter_and_view_room_types_but_cannot_mutate(): void
    {
        $frontDesk = User::factory()->create();

        $deluxe = RoomType::query()->create([
            'name' => 'Deluxe Room',
            'base_price' => 3500,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        RoomType::query()->create([
            'name' => 'Presidential Suite',
            'base_price' => 15000,
            'max_occupancy' => 4,
            'bed_type' => '2 King Beds',
            'status' => RoomTypeStatus::INACTIVE,
        ]);

        Sanctum::actingAs($frontDesk);

        $this->getJson('/api/room-types?status=active&max_price=4000')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $deluxe->id);

        $this->getJson("/api/room-types/{$deluxe->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Deluxe Room');

        $this->postJson('/api/room-types', [
            'name' => 'New Room',
            'base_price' => 2000,
            'max_occupancy' => 2,
            'bed_type' => '1 Queen Bed',
        ])->assertForbidden();

        $this->putJson("/api/room-types/{$deluxe->id}", [
            'name' => 'Renamed Deluxe',
            'base_price' => 3900,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
            'status' => 'active',
        ])->assertForbidden();

        $this->deleteJson("/api/room-types/{$deluxe->id}")
            ->assertForbidden();
    }

    public function test_validation_rejects_invalid_room_type_payloads_and_duplicate_names(): void
    {
        $admin = User::factory()->admin()->create();
        RoomType::query()->create([
            'name' => 'Superior Room',
            'base_price' => 4000,
            'max_occupancy' => 2,
            'bed_type' => '1 Queen Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        Sanctum::actingAs($admin);

        $this->postJson('/api/room-types', [
            'name' => 'Superior Room',
            'base_price' => -100,
            'max_occupancy' => 0,
            'bed_type' => '',
            'status' => 'archived',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'base_price', 'max_occupancy', 'bed_type', 'status']);
    }

    public function test_cannot_delete_room_type_that_has_assigned_physical_rooms(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $roomType = RoomType::query()->create([
            'name' => 'Family Room',
            'base_price' => 7000,
            'max_occupancy' => 4,
            'bed_type' => '2 Queen Beds',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        Room::query()->create([
            'room_type_id' => $roomType->id,
            'room_number' => '405',
            'floor' => 4,
            'status' => RoomStatus::AVAILABLE,
        ]);

        $this->deleteJson("/api/room-types/{$roomType->id}")
            ->assertUnprocessable();

        $this->assertNotSoftDeleted('room_types', ['id' => $roomType->id]);
    }

    public function test_index_returns_global_summary_counts_across_pagination_and_filters(): void
    {
        $manager = User::factory()->manager()->create();
        Sanctum::actingAs($manager);

        // Empty database returns zeroed summary counts
        $this->getJson('/api/room-types')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('summary', [
                'total' => 0,
                'active' => 0,
                'inactive' => 0,
            ]);

        RoomType::query()->create([
            'name' => 'Alpha Room',
            'base_price' => 2500,
            'max_occupancy' => 2,
            'bed_type' => '1 Queen Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);
        RoomType::query()->create([
            'name' => 'Beta Room',
            'base_price' => 3500,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);
        RoomType::query()->create([
            'name' => 'Gamma Suite',
            'base_price' => 8000,
            'max_occupancy' => 4,
            'bed_type' => '2 King Beds',
            'status' => RoomTypeStatus::INACTIVE,
        ]);
        $archived = RoomType::query()->create([
            'name' => 'Archived Suite',
            'base_price' => 9000,
            'max_occupancy' => 4,
            'bed_type' => '2 King Beds',
            'status' => RoomTypeStatus::ACTIVE,
        ]);
        $archived->delete();

        // Filter to active + per_page=1: data has 1 item, meta.total is 2, summary stays global (3 total, 2 active, 1 inactive)
        $this->getJson('/api/room-types?status=active&per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('summary', [
                'total' => 3,
                'active' => 2,
                'inactive' => 1,
            ]);
    }
}
