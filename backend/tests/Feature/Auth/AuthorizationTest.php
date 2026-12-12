<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_user_has_permission_and_gates_follow_seeded_rbac_matrix(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->manager()->create();
        $frontDesk = User::factory()->create();

        // Preserve existing hasRole() behavior
        $this->assertTrue($admin->hasRole(UserRole::ADMIN));
        $this->assertTrue($manager->hasRole(UserRole::MANAGER));
        $this->assertTrue($frontDesk->hasRole(UserRole::FRONT_DESK));
        $this->assertFalse($frontDesk->hasRole(UserRole::ADMIN, UserRole::MANAGER));

        // Admin permissions
        $this->assertTrue($admin->hasPermission('settings.update'));
        $this->assertTrue($admin->hasPermission('staff_profiles.manage'));
        $this->assertTrue($admin->hasPermission('room_types.manage'));
        $this->assertTrue(Gate::forUser($admin)->allows('roles.manage'));

        // Manager permissions
        $this->assertTrue($manager->hasPermission('staff_profiles.manage'));
        $this->assertTrue($manager->hasPermission('room_types.manage'));
        $this->assertTrue($manager->hasPermission('housekeeping.assign'));
        $this->assertTrue($manager->hasPermission('maintenance.verify_close'));
        $this->assertFalse($manager->hasPermission('settings.update'));
        $this->assertFalse($manager->hasPermission('users.create'));
        $this->assertFalse(Gate::forUser($manager)->allows('roles.manage'));

        // Front Desk permissions
        $this->assertTrue($frontDesk->hasPermission('staff_profiles.view'));
        $this->assertTrue($frontDesk->hasPermission('room_types.view'));
        $this->assertTrue($frontDesk->hasPermission('housekeeping.confirm_readiness'));
        $this->assertFalse($frontDesk->hasPermission('staff_profiles.manage'));
        $this->assertFalse($frontDesk->hasPermission('room_types.manage'));
        $this->assertFalse($frontDesk->hasPermission('housekeeping.assign'));
        $this->assertFalse($frontDesk->hasPermission('maintenance.verify_close'));
        $this->assertTrue($frontDesk->hasAnyPermission('room_types.manage', 'room_types.view'));
        $this->assertFalse($frontDesk->hasAnyPermission('room_types.manage', 'settings.update'));
    }

    public function test_authorization_reads_from_rbac_database_dynamically_without_hardcoding(): void
    {
        $manager = User::factory()->manager()->create();
        $managerRole = Role::query()->where('slug', UserRole::MANAGER->value)->firstOrFail();
        $roomTypesManage = Permission::query()->where('name', 'room_types.manage')->firstOrFail();

        Sanctum::actingAs($manager);

        $this->postJson('/api/room-types', [
            'name' => 'Initial Suite',
            'base_price' => 5000,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
        ])->assertCreated();

        // Revoke room_types.manage from manager in the database
        $managerRole->permissions()->detach($roomTypesManage->id);
        $manager->flushPermissionCache();

        $this->postJson('/api/room-types', [
            'name' => 'Blocked Suite',
            'base_price' => 5500,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');
    }

    public function test_unauthenticated_requests_return_401_and_unauthorized_requests_return_403(): void
    {
        $this->getJson('/api/staff-profiles')->assertUnauthorized();
        $this->postJson('/api/staff-profiles', [])->assertUnauthorized();
        $this->getJson('/api/room-types')->assertUnauthorized();
        $this->postJson('/api/room-types', [])->assertUnauthorized();

        $frontDesk = User::factory()->create();
        Sanctum::actingAs($frontDesk);

        $this->getJson('/api/staff-profiles')->assertOk();
        $this->getJson('/api/room-types')->assertOk();

        $this->postJson('/api/staff-profiles', [
            'first_name' => 'Elena',
            'last_name' => 'Mendoza',
            'department' => 'housekeeping',
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');

        $this->postJson('/api/room-types', [
            'name' => 'Deluxe Room',
            'base_price' => 3500,
            'max_occupancy' => 2,
            'bed_type' => '1 King Bed',
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');
    }

    public function test_inactive_user_is_rejected_with_403_even_if_role_has_permission(): void
    {
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $token = $inactiveAdmin->createToken('test-device')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/room-types')
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account is inactive. Please contact an administrator.');
    }
}
