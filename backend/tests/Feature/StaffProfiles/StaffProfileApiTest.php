<?php

namespace Tests\Feature\StaffProfiles;

use App\Enums\EmploymentStatus;
use App\Enums\HousekeepingPriority;
use App\Enums\HousekeepingTaskStatus;
use App\Enums\HousekeepingTaskType;
use App\Enums\RoomStatus;
use App\Enums\RoomTypeStatus;
use App\Enums\StaffDepartment;
use App\Http\Controllers\Api\StaffProfileController;
use App\Http\Requests\StaffProfiles\StoreStaffProfileRequest;
use App\Models\HousekeepingTask;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\StaffProfile;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class StaffProfileApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_manager_can_create_non_login_housekeeping_and_maintenance_staff_profiles(): void
    {
        $manager = User::factory()->manager()->create();
        Sanctum::actingAs($manager);

        $hkResponse = $this->postJson('/api/staff-profiles', [
            'first_name' => 'Elena',
            'last_name' => 'Mendoza',
            'department' => StaffDepartment::HOUSEKEEPING->value,
            'position' => 'Room Attendant',
            'contact_number' => '+63 917 100 2000',
            'hire_date' => '2026-01-15',
        ]);

        $hkResponse->assertCreated()
            ->assertJsonPath('data.employee_number', 'EMP-0001')
            ->assertJsonPath('data.full_name', 'Elena Mendoza')
            ->assertJsonPath('data.department', 'housekeeping')
            ->assertJsonPath('data.employment_status', 'active')
            ->assertJsonPath('data.user_id', null)
            ->assertJsonPath('data.has_user_account', false);

        $mntResponse = $this->postJson('/api/staff-profiles', [
            'first_name' => 'Ramon',
            'last_name' => 'Dela Torre',
            'department' => StaffDepartment::MAINTENANCE->value,
            'position' => 'HVAC Technician',
        ]);

        $mntResponse->assertCreated()
            ->assertJsonPath('data.employee_number', 'EMP-0002')
            ->assertJsonPath('data.department', 'maintenance')
            ->assertJsonPath('data.user_id', null);

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => StaffProfile::class,
            'event' => 'created',
            'causer_id' => $manager->id,
        ]);
    }

    public function test_admin_can_link_optional_system_user_to_front_office_or_management_profile(): void
    {
        $admin = User::factory()->admin()->create();
        $frontDeskUser = User::factory()->create([
            'name' => 'Carla Santos',
            'email' => 'carla@resotel.hotel',
        ]);

        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/staff-profiles', [
            'user_id' => $frontDeskUser->id,
            'employee_number' => 'EMP-FD-01',
            'first_name' => 'Carla',
            'last_name' => 'Santos',
            'department' => StaffDepartment::FRONT_OFFICE->value,
            'position' => 'Front Desk Associate',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.employee_number', 'EMP-FD-01')
            ->assertJsonPath('data.user_id', $frontDeskUser->id)
            ->assertJsonPath('data.has_user_account', true)
            ->assertJsonPath('data.user.email', 'carla@resotel.hotel');
    }

    public function test_validation_rejects_invalid_fields_duplicates_and_user_links_on_non_login_departments(): void
    {
        $admin = User::factory()->admin()->create();
        $frontDeskUser = User::factory()->create();

        StaffProfile::query()->create([
            'user_id' => $frontDeskUser->id,
            'employee_number' => 'EMP-0099',
            'first_name' => 'Existing',
            'last_name' => 'Staff',
            'department' => StaffDepartment::FRONT_OFFICE,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        Sanctum::actingAs($admin);

        // Missing required fields & invalid enums
        $this->postJson('/api/staff-profiles', [
            'department' => 'kitchen',
            'employment_status' => 'retired',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['first_name', 'last_name', 'department', 'employment_status']);

        // Duplicate employee_number and duplicate user_id
        $this->postJson('/api/staff-profiles', [
            'user_id' => $frontDeskUser->id,
            'employee_number' => 'EMP-0099',
            'first_name' => 'Another',
            'last_name' => 'Person',
            'department' => StaffDepartment::MANAGEMENT->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id', 'employee_number']);

        // Disallow linking a login account to housekeeping or maintenance employee
        $anotherUser = User::factory()->manager()->create();
        $this->postJson('/api/staff-profiles', [
            'user_id' => $anotherUser->id,
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'department' => StaffDepartment::HOUSEKEEPING->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);
    }

    public function test_front_desk_can_list_filter_and_view_staff_profiles_but_cannot_mutate(): void
    {
        $frontDesk = User::factory()->create();
        $managerUser = User::factory()->manager()->create();

        $hk = StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-0010',
            'first_name' => 'Liza',
            'last_name' => 'Villanueva',
            'department' => StaffDepartment::HOUSEKEEPING,
            'position' => 'Senior Attendant',
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        StaffProfile::query()->create([
            'user_id' => $managerUser->id,
            'employee_number' => 'EMP-0011',
            'first_name' => 'Paolo',
            'last_name' => 'Cruz',
            'department' => StaffDepartment::MANAGEMENT,
            'position' => 'Operations Manager',
            'employment_status' => EmploymentStatus::ON_LEAVE,
        ]);

        Sanctum::actingAs($frontDesk);

        $this->getJson('/api/staff-profiles?department=housekeeping&has_account=false')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $hk->id);

        $this->getJson("/api/staff-profiles/{$hk->id}")
            ->assertOk()
            ->assertJsonPath('data.employee_number', 'EMP-0010');

        $this->patchJson("/api/staff-profiles/{$hk->id}", ['position' => 'Lead'])
            ->assertForbidden();

        $this->deleteJson("/api/staff-profiles/{$hk->id}")
            ->assertForbidden();
    }

    public function test_manager_can_update_and_soft_delete_staff_profile_unless_open_tasks_exist(): void
    {
        $manager = User::factory()->manager()->create();
        Sanctum::actingAs($manager);

        $staff = StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-0020',
            'first_name' => 'Carlo',
            'last_name' => 'Bautista',
            'department' => StaffDepartment::HOUSEKEEPING,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $this->patchJson("/api/staff-profiles/{$staff->id}", [
            'employment_status' => EmploymentStatus::ON_LEAVE->value,
            'position' => 'Floor Attendant',
        ])
            ->assertOk()
            ->assertJsonPath('data.employment_status', 'on_leave')
            ->assertJsonPath('data.position', 'Floor Attendant');

        // Assign an open housekeeping task -> deletion must be blocked
        $roomType = RoomType::query()->create([
            'name' => 'Standard Room',
            'base_price' => 2500,
            'max_occupancy' => 2,
            'bed_type' => '1 Queen Bed',
            'status' => RoomTypeStatus::ACTIVE,
        ]);

        $room = Room::query()->create([
            'room_type_id' => $roomType->id,
            'room_number' => '101',
            'floor' => 1,
            'status' => RoomStatus::CLEANING,
        ]);

        $task = HousekeepingTask::query()->create([
            'task_code' => 'HK-000001',
            'room_id' => $room->id,
            'task_type' => HousekeepingTaskType::CLEANING,
            'priority' => HousekeepingPriority::NORMAL,
            'status' => HousekeepingTaskStatus::PENDING,
            'assigned_staff_id' => $staff->id,
            'assigned_by' => $manager->id,
            'assigned_at' => now(),
        ]);

        $this->deleteJson("/api/staff-profiles/{$staff->id}")
            ->assertUnprocessable();

        // Mark task completed -> soft delete now succeeds while preserving row for FK history
        $task->update([
            'status' => HousekeepingTaskStatus::COMPLETED,
            'completed_at' => now(),
            'verified_at' => now(),
        ]);

        $this->deleteJson("/api/staff-profiles/{$staff->id}")
            ->assertOk();

        $this->assertSoftDeleted('staff_profiles', ['id' => $staff->id]);
    }

    public function test_index_returns_global_summary_counts_across_pagination_and_filters(): void
    {
        $frontDesk = User::factory()->create();
        $managerUser = User::factory()->manager()->create();

        Sanctum::actingAs($frontDesk);

        // Empty database returns zeroed summary counts
        $this->getJson('/api/staff-profiles')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('summary', [
                'total' => 0,
                'active' => 0,
                'on_leave' => 0,
                'inactive' => 0,
                'terminated' => 0,
                'with_account' => 0,
                'without_account' => 0,
                'by_department' => [
                    'administration' => 0,
                    'management' => 0,
                    'front_office' => 0,
                    'housekeeping' => 0,
                    'maintenance' => 0,
                ],
            ]);

        StaffProfile::query()->create([
            'user_id' => $managerUser->id,
            'employee_number' => 'EMP-1001',
            'first_name' => 'Ana',
            'last_name' => 'Cruz',
            'department' => StaffDepartment::MANAGEMENT,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);
        StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-1002',
            'first_name' => 'Ben',
            'last_name' => 'Reyes',
            'department' => StaffDepartment::HOUSEKEEPING,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);
        StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-1003',
            'first_name' => 'Carlo',
            'last_name' => 'Diaz',
            'department' => StaffDepartment::HOUSEKEEPING,
            'employment_status' => EmploymentStatus::ON_LEAVE,
        ]);
        StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-1004',
            'first_name' => 'Dan',
            'last_name' => 'Torres',
            'department' => StaffDepartment::MAINTENANCE,
            'employment_status' => EmploymentStatus::TERMINATED,
        ]);
        $archived = StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-1005',
            'first_name' => 'Deleted',
            'last_name' => 'Staff',
            'department' => StaffDepartment::MAINTENANCE,
            'employment_status' => EmploymentStatus::INACTIVE,
        ]);
        $archived->delete();

        $this->getJson('/api/staff-profiles?department=housekeeping&per_page=1&page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('summary', [
                'total' => 4,
                'active' => 2,
                'on_leave' => 1,
                'inactive' => 0,
                'terminated' => 1,
                'with_account' => 1,
                'without_account' => 3,
                'by_department' => [
                    'administration' => 0,
                    'management' => 1,
                    'front_office' => 0,
                    'housekeeping' => 2,
                    'maintenance' => 1,
                ],
            ]);
    }

    public function test_staff_profile_resource_restricts_account_and_hr_fields_by_permission_across_roles(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->manager()->create([
            'name' => 'Paolo Cruz',
            'email' => 'paolo.manager@resotel.hotel',
        ]);
        $frontDesk = User::factory()->create();

        $profile = StaffProfile::query()->create([
            'user_id' => $manager->id,
            'employee_number' => 'EMP-SEC-01',
            'first_name' => 'Paolo',
            'last_name' => 'Cruz',
            'department' => StaffDepartment::MANAGEMENT,
            'position' => 'Operations Manager',
            'contact_number' => '+63 917 888 1111',
            'employment_status' => EmploymentStatus::ACTIVE,
            'hire_date' => '2024-05-01',
            'notes' => 'Confidential HR review note',
        ]);

        // 1) Front Desk (staff_profiles.view only — lacks users.view and staff_profiles.manage)
        // MUST NOT receive user account details, user_id, hire_date, or HR notes
        Sanctum::actingAs($frontDesk);

        $fdShow = $this->getJson("/api/staff-profiles/{$profile->id}")->assertOk();
        $fdShow->assertJsonPath('data.employee_number', 'EMP-SEC-01')
            ->assertJsonPath('data.full_name', 'Paolo Cruz')
            ->assertJsonPath('data.has_user_account', true)
            ->assertJsonMissingPath('data.user')
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.hire_date')
            ->assertJsonMissingPath('data.notes');

        $fdIndex = $this->getJson('/api/staff-profiles')->assertOk();
        $fdIndex->assertJsonMissingPath('data.0.user')
            ->assertJsonMissingPath('data.0.user_id')
            ->assertJsonMissingPath('data.0.hire_date')
            ->assertJsonMissingPath('data.0.notes');

        // Malformed query params return 422 instead of 500
        $this->getJson('/api/staff-profiles?search[]=bad&department[]=management')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['search', 'department']);

        // 2) Manager (holds users.view and staff_profiles.manage) receives account & HR details
        Sanctum::actingAs($manager);
        $this->getJson("/api/staff-profiles/{$profile->id}")
            ->assertOk()
            ->assertJsonPath('data.user_id', $manager->id)
            ->assertJsonPath('data.user.email', 'paolo.manager@resotel.hotel')
            ->assertJsonPath('data.user.role', 'manager')
            ->assertJsonPath('data.user.is_active', true)
            ->assertJsonPath('data.hire_date', '2024-05-01')
            ->assertJsonPath('data.notes', 'Confidential HR review note');

        // 3) Administrator receives account & HR details
        Sanctum::actingAs($admin);
        $this->getJson("/api/staff-profiles/{$profile->id}")
            ->assertOk()
            ->assertJsonPath('data.user.email', 'paolo.manager@resotel.hotel')
            ->assertJsonPath('data.hire_date', '2024-05-01')
            ->assertJsonPath('data.notes', 'Confidential HR review note');
    }

    public function test_employee_number_generator_retries_on_collision_handles_exhaustion_and_preserves_format(): void
    {
        $manager = User::factory()->manager()->create();

        StaffProfile::query()->create([
            'employee_number' => 'EMP-0001',
            'first_name' => 'Seed',
            'last_name' => 'One',
            'department' => StaffDepartment::HOUSEKEEPING,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);
        StaffProfile::query()->create([
            'employee_number' => 'EMP-CUSTOM-99',
            'first_name' => 'Seed',
            'last_name' => 'Custom',
            'department' => StaffDepartment::HOUSEKEEPING,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $buildStoreRequest = static function (array $payload) use ($manager): StoreStaffProfileRequest {
            $req = StoreStaffProfileRequest::create('/api/staff-profiles', 'POST', $payload);
            $req->setUserResolver(static fn () => $manager);
            $req->setContainer(app());
            $req->setRedirector(app('redirect'));
            $req->validateResolved();

            return $req;
        };

        // 1) First attempt collides on EMP-0001 -> retries cleanly and generates EMP-0002
        $retryingController = new class extends StaffProfileController
        {
            public int $attempts = 0;

            protected function generateNextEmployeeNumber(int $minSequence = 0): string
            {
                $this->attempts++;
                if ($this->attempts === 1) {
                    return 'EMP-0001';
                }

                return parent::generateNextEmployeeNumber($minSequence);
            }
        };

        $resp = $retryingController->store($buildStoreRequest([
            'first_name' => 'Retry',
            'last_name' => 'Success',
            'department' => StaffDepartment::HOUSEKEEPING->value,
        ]));

        $this->assertSame(201, $resp->getStatusCode());
        $this->assertSame(2, $retryingController->attempts);
        $this->assertSame('EMP-0002', $resp->getData(true)['data']['employee_number']);

        // 2) Persistent collision exhausts retries cleanly
        $exhaustingController = new class extends StaffProfileController
        {
            public int $attempts = 0;

            protected function generateNextEmployeeNumber(int $minSequence = 0): string
            {
                $this->attempts++;

                return 'EMP-0001';
            }
        };

        $profilesBefore = StaffProfile::query()->count();
        try {
            $exhaustingController->store($buildStoreRequest([
                'first_name' => 'Retry',
                'last_name' => 'Exhausted',
                'department' => StaffDepartment::MAINTENANCE->value,
            ]));
            $this->fail('Expected RuntimeException on employee_number retry exhaustion.');
        } catch (RuntimeException $e) {
            $this->assertSame(10, $exhaustingController->attempts);
            $this->assertInstanceOf(QueryException::class, $e->getPrevious());
        }

        $this->assertSame($profilesBefore, StaffProfile::query()->count());
    }

    public function test_manager_cannot_assign_replace_or_remove_user_id_on_staff_profiles(): void
    {
        $manager = User::factory()->manager()->create();
        $admin = User::factory()->admin()->create();
        $frontDeskA = User::factory()->create();
        $frontDeskB = User::factory()->create();

        $linkedProfile = StaffProfile::query()->create([
            'user_id' => $frontDeskA->id,
            'employee_number' => 'EMP-5001',
            'first_name' => 'Linked',
            'last_name' => 'Desk',
            'department' => StaffDepartment::FRONT_OFFICE,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $unlinkedProfile = StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-5002',
            'first_name' => 'Unlinked',
            'last_name' => 'Desk',
            'department' => StaffDepartment::FRONT_OFFICE,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        Sanctum::actingAs($manager);

        // 1) Manager cannot create a staff profile with user_id assigned
        $this->postJson('/api/staff-profiles', [
            'user_id' => $admin->id,
            'first_name' => 'Spoofed',
            'last_name' => 'Link',
            'department' => StaffDepartment::MANAGEMENT->value,
        ])->assertForbidden();

        // 2) Manager cannot attach user_id to an unlinked profile
        $this->patchJson("/api/staff-profiles/{$unlinkedProfile->id}", [
            'user_id' => $frontDeskB->id,
        ])->assertForbidden();

        // 3) Manager cannot replace user_id on a linked profile
        $this->patchJson("/api/staff-profiles/{$linkedProfile->id}", [
            'user_id' => $frontDeskB->id,
        ])->assertForbidden();

        // 4) Manager cannot remove/detach user_id from a linked profile
        $this->patchJson("/api/staff-profiles/{$linkedProfile->id}", [
            'user_id' => null,
        ])->assertForbidden();

        $this->assertSame($frontDeskA->id, $linkedProfile->fresh()->user_id);
        $this->assertNull($unlinkedProfile->fresh()->user_id);

        // 5) Manager can still legitimately update non-account directory fields on both profiles
        $this->patchJson("/api/staff-profiles/{$linkedProfile->id}", [
            'position' => 'Senior Front Desk Associate',
        ])->assertOk()->assertJsonPath('data.position', 'Senior Front Desk Associate');

        $this->assertSame($frontDeskA->id, $linkedProfile->fresh()->user_id);
    }
}
