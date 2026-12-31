<?php

namespace Tests\Feature\Maintenance;

use App\Enums\EmploymentStatus;
use App\Enums\MaintenanceCategory;
use App\Enums\MaintenanceLocationType;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceRequestStatus;
use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Enums\StaffDepartment;
use App\Models\MaintenanceRequest;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Models\RoomType;
use App\Models\StaffProfile;
use App\Models\User;
use Database\Seeders\MaintenanceSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoomTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class MaintenanceSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(RoomTypeSeeder::class);
    }

    public function test_maintenance_seeder_populates_all_statuses_priorities_categories_and_is_idempotent(): void
    {
        // Pre-seed existing UAT records that must remain untouched
        $uatType = RoomType::query()->create([
            'name' => 'UAT Deluxe Queen',
            'base_price' => 3500.00,
            'max_occupancy' => 2,
            'bed_type' => '1 Queen Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $uatOccupied = Room::query()->create([
            'room_type_id' => $uatType->id,
            'room_number' => 'UAT-101',
            'floor' => 1,
            'status' => RoomStatus::OCCUPIED,
        ]);

        $uatCleaning = Room::query()->create([
            'room_type_id' => $uatType->id,
            'room_number' => 'UAT-102',
            'floor' => 1,
            'status' => RoomStatus::CLEANING,
        ]);

        $uatHkStaff = StaffProfile::query()->create([
            'employee_number' => 'EMP-0001',
            'first_name' => 'UAT Rosa',
            'last_name' => 'Mendoza',
            'department' => StaffDepartment::HOUSEKEEPING,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $this->seed(MaintenanceSeeder::class);

        $this->assertSame(18, MaintenanceRequest::query()->count());

        // Covers all 5 statuses
        foreach (MaintenanceRequestStatus::values() as $status) {
            $this->assertTrue(
                MaintenanceRequest::query()->where('status', $status)->exists(),
                "Expected seeded record with status '{$status}'."
            );
        }

        // Covers all 4 priorities
        foreach (MaintenancePriority::values() as $priority) {
            $this->assertTrue(
                MaintenanceRequest::query()->where('priority', $priority)->exists(),
                "Expected seeded record with priority '{$priority}'."
            );
        }

        // Covers all 6 categories
        foreach (MaintenanceCategory::values() as $category) {
            $this->assertTrue(
                MaintenanceRequest::query()->where('category', $category)->exists(),
                "Expected seeded record with category '{$category}'."
            );
        }

        // Covers both location types, assigned & unassigned, OOS & non-OOS
        $this->assertTrue(MaintenanceRequest::query()->where('location_type', MaintenanceLocationType::GUEST_ROOM->value)->exists());
        $this->assertTrue(MaintenanceRequest::query()->where('location_type', MaintenanceLocationType::COMMON_AREA->value)->exists());
        $this->assertTrue(MaintenanceRequest::query()->whereNull('assigned_staff_id')->exists());
        $this->assertTrue(MaintenanceRequest::query()->whereNotNull('assigned_staff_id')->exists());
        $this->assertTrue(MaintenanceRequest::query()->where('room_out_of_service', true)->exists());

        // Existing UAT records are preserved untouched
        $this->assertSame(RoomStatus::OCCUPIED, $uatOccupied->fresh()->status);
        $this->assertSame(RoomStatus::CLEANING, $uatCleaning->fresh()->status);
        $this->assertSame('EMP-0001', $uatHkStaff->fresh()->employee_number);
        $this->assertSame(StaffDepartment::HOUSEKEEPING, $uatHkStaff->fresh()->department);

        // QA-201 & QA-202 hold linked RoomStatusLog source entries for cancel restoration
        $qa201 = Room::query()->where('room_number', 'QA-201')->firstOrFail();
        $this->assertSame(RoomStatus::MAINTENANCE, $qa201->status);
        $this->assertGreaterThan(0, RoomStatusLog::query()->where('room_id', $qa201->id)->count());

        $qa203 = Room::query()->where('room_number', 'QA-203')->firstOrFail();
        $this->assertSame(RoomStatus::AVAILABLE, $qa203->status);

        // Running a second time is strictly idempotent and does not overwrite edits
        $edited = MaintenanceRequest::query()->where('request_code', 'MNT-QA-0001')->firstOrFail();
        $edited->update(['description' => 'Edited during QA testing']);

        $staffCountBefore = StaffProfile::withTrashed()->count();
        $roomCountBefore = Room::withTrashed()->count();
        $logCountBefore = RoomStatusLog::query()->count();

        $this->seed(MaintenanceSeeder::class);

        $this->assertSame(18, MaintenanceRequest::query()->count());
        $this->assertSame($staffCountBefore, StaffProfile::withTrashed()->count());
        $this->assertSame($roomCountBefore, Room::withTrashed()->count());
        $this->assertSame($logCountBefore, RoomStatusLog::query()->count());
        $this->assertSame('Edited during QA testing', $edited->fresh()->description);

        // Real operational code sequence still starts at MNT-000001
        $manager = User::factory()->manager()->create();
        Sanctum::actingAs($manager);
        $this->postJson('/api/maintenance-requests', [
            'location_type' => MaintenanceLocationType::COMMON_AREA->value,
            'common_location' => 'Main Entrance',
            'category' => MaintenanceCategory::GENERAL->value,
            'description' => 'Automatic door sensor check',
        ])
            ->assertCreated()
            ->assertJsonPath('data.request_code', 'MNT-000001');
    }

    public function test_maintenance_seeder_refuses_to_run_in_production_environment(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('production');
            app(MaintenanceSeeder::class)->run();
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_maintenance_seeder_reuses_existing_active_maintenance_staff_without_duplicating(): void
    {
        $existingTech1 = StaffProfile::query()->create([
            'employee_number' => 'EMP-REAL-01',
            'first_name' => 'Carlos',
            'last_name' => 'Reyes',
            'department' => StaffDepartment::MAINTENANCE,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $existingTech2 = StaffProfile::query()->create([
            'employee_number' => 'EMP-REAL-02',
            'first_name' => 'Miguel',
            'last_name' => 'Cruz',
            'department' => StaffDepartment::MAINTENANCE,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $this->seed(MaintenanceSeeder::class);

        $this->assertDatabaseMissing('staff_profiles', ['employee_number' => 'EMP-MNT-901']);
        $this->assertTrue(
            MaintenanceRequest::query()->where('assigned_staff_id', $existingTech1->id)->exists()
        );
        $this->assertTrue(
            MaintenanceRequest::query()->where('assigned_staff_id', $existingTech2->id)->exists()
        );
    }
}
