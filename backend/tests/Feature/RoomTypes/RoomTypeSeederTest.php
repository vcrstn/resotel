<?php

namespace Tests\Feature\RoomTypes;

use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Models\Room;
use App\Models\RoomType;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RoomTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class RoomTypeSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_type_seeder_creates_exact_public_room_types(): void
    {
        $this->seed(RoomTypeSeeder::class);

        $this->assertDatabaseCount('room_types', 3);

        $this->assertDatabaseHas('room_types', [
            'name' => 'Deluxe Room',
            'base_price' => '4800.00',
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
            'status' => RoomTypeStatus::ACTIVE->value,
        ]);

        $this->assertDatabaseHas('room_types', [
            'name' => 'Executive Suite',
            'base_price' => '8200.00',
            'max_occupancy' => 3,
            'bed_type' => '1 King Bed + Sofa Bed',
            'status' => RoomTypeStatus::ACTIVE->value,
        ]);

        $this->assertDatabaseHas('room_types', [
            'name' => 'Presidential Suite',
            'base_price' => '16500.00',
            'max_occupancy' => 4,
            'bed_type' => '2 King Beds',
            'status' => RoomTypeStatus::ACTIVE->value,
        ]);
    }

    public function test_room_type_seeder_is_idempotent_and_preserves_existing_uat_and_customized_records(): void
    {
        $uatQueen = RoomType::query()->create([
            'name' => 'UAT Deluxe Queen',
            'base_price' => 3500.00,
            'max_occupancy' => 2,
            'bed_type' => '1 Queen Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $uatRoom = Room::query()->create([
            'room_type_id' => $uatQueen->id,
            'room_number' => 'UAT-101',
            'floor' => 1,
            'status' => RoomStatus::AVAILABLE,
        ]);

        $customizedDeluxe = RoomType::query()->create([
            'name' => 'Deluxe Room',
            'description' => 'Custom admin description',
            'base_price' => 5200.00,
            'max_occupancy' => 2,
            'bed_type' => '2 Single Beds',
            'status' => RoomTypeStatus::INACTIVE,
        ]);

        $this->seed(RoomTypeSeeder::class);
        $this->seed(RoomTypeSeeder::class);

        $this->assertDatabaseCount('room_types', 4);

        // Existing UAT room type and physical room are preserved untouched.
        $this->assertDatabaseHas('room_types', [
            'id' => $uatQueen->id,
            'name' => 'UAT Deluxe Queen',
            'base_price' => '3500.00',
        ]);
        $this->assertDatabaseHas('rooms', [
            'id' => $uatRoom->id,
            'room_number' => 'UAT-101',
            'room_type_id' => $uatQueen->id,
        ]);

        // Existing room type matching a public name is not overwritten.
        $this->assertDatabaseHas('room_types', [
            'id' => $customizedDeluxe->id,
            'name' => 'Deluxe Room',
            'description' => 'Custom admin description',
            'base_price' => '5200.00',
            'bed_type' => '2 Single Beds',
            'status' => RoomTypeStatus::INACTIVE->value,
        ]);
    }

    public function test_room_type_seeder_skips_soft_deleted_public_room_type_without_failing(): void
    {
        $archived = RoomType::query()->create([
            'name' => 'Executive Suite',
            'base_price' => 8200.00,
            'max_occupancy' => 3,
            'bed_type' => '1 King Bed + Sofa Bed',
            'status' => RoomTypeStatus::INACTIVE,
        ]);
        $archived->delete();

        $this->seed(RoomTypeSeeder::class);

        $this->assertSame(3, RoomType::withTrashed()->count());
        $this->assertSoftDeleted('room_types', ['id' => $archived->id]);
        $this->assertDatabaseHas('room_types', ['name' => 'Deluxe Room']);
        $this->assertDatabaseHas('room_types', ['name' => 'Presidential Suite']);
    }

    public function test_database_seeder_includes_public_room_types(): void
    {
        Config::set('resotel.admin.email', 'admin@resotel.hotel');
        Config::set('resotel.admin.name', 'Admin User');
        Config::set('resotel.admin.password', 'RealAdminPass!2026');

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('room_types', ['name' => 'Deluxe Room', 'base_price' => '4800.00']);
        $this->assertDatabaseHas('room_types', ['name' => 'Executive Suite', 'base_price' => '8200.00']);
        $this->assertDatabaseHas('room_types', ['name' => 'Presidential Suite', 'base_price' => '16500.00']);
    }
}
