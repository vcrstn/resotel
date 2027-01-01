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

    public function test_login_and_me_expose_identical_database_permissions_for_all_system_roles(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin-perms@resotel.hotel',
            'password' => 'ResotelPass!2026',
        ]);
        $manager = User::factory()->manager()->create([
            'email' => 'manager-perms@resotel.hotel',
            'password' => 'ResotelPass!2026',
        ]);
        $frontDesk = User::factory()->create([
            'email' => 'frontdesk-perms@resotel.hotel',
            'password' => 'ResotelPass!2026',
        ]);

        $cases = [
            [
                'user' => $admin,
                'expectedCount' => 48,
                'mustInclude' => ['dashboard.view', 'inquiries.view', 'inquiries.update', 'guests.delete', 'reports.view', 'settings.view', 'settings.update', 'users.create', 'roles.manage', 'housekeeping.delete', 'activity_logs.view'],
                'mustExclude' => [],
            ],
            [
                'user' => $manager,
                'expectedCount' => 39,
                'mustInclude' => ['dashboard.view', 'inquiries.view', 'inquiries.update', 'guests.update', 'reports.view', 'settings.view', 'payments.void', 'housekeeping.assign', 'maintenance.verify_close'],
                'mustExclude' => ['guests.delete', 'settings.update', 'users.create', 'roles.manage', 'housekeeping.delete', 'activity_logs.view'],
            ],
            [
                'user' => $frontDesk,
                'expectedCount' => 25,
                'mustInclude' => ['dashboard.view', 'inquiries.view', 'inquiries.update', 'guests.update', 'front_desk.check_in', 'front_desk.check_out', 'payments.record', 'housekeeping.confirm_readiness'],
                'mustExclude' => ['guests.delete', 'reports.view', 'settings.view', 'settings.update', 'payments.void', 'housekeeping.assign', 'housekeeping.cancel', 'housekeeping.delete', 'maintenance.verify_close', 'activity_logs.view'],
            ],
        ];

        foreach ($cases as $case) {
            /** @var User $account */
            $account = $case['user'];

            $loginResponse = $this->postJson('/api/auth/login', [
                'email' => $account->email,
                'password' => 'ResotelPass!2026',
            ]);

            $loginResponse->assertOk()
                ->assertJsonStructure([
                    'user' => [
                        'id',
                        'name',
                        'email',
                        'role',
                        'role_label',
                        'is_active',
                        'last_login_at',
                        'permissions',
                    ],
                ]);

            $token = (string) $loginResponse->json('token');
            $loginUser = $loginResponse->json('user');

            $this->app['auth']->forgetGuards();

            $meResponse = $this->withHeader('Authorization', 'Bearer '.$token)
                ->getJson('/api/auth/me');

            $meResponse->assertOk();
            $meUser = $meResponse->json('user');

            $this->assertSame($loginUser, $meUser);
            $this->assertIsArray($meUser['permissions']);
            $this->assertCount($case['expectedCount'], $meUser['permissions']);

            $sorted = $meUser['permissions'];
            sort($sorted);
            $this->assertSame($sorted, $meUser['permissions']);

            foreach ($case['mustInclude'] as $permission) {
                $this->assertContains($permission, $meUser['permissions']);
            }

            foreach ($case['mustExclude'] as $permission) {
                $this->assertNotContains($permission, $meUser['permissions']);
            }
        }
    }

    public function test_me_endpoint_reflects_live_database_permission_changes_without_hardcoding(): void
    {
        $manager = User::factory()->manager()->create();
        $token = $manager->createToken('test-device')->plainTextToken;

        $initialMe = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/auth/me');

        $initialMe->assertOk();
        $this->assertContains('reports.view', $initialMe->json('user.permissions'));

        $managerRole = Role::query()->where('slug', UserRole::MANAGER->value)->firstOrFail();
        $reportsView = Permission::query()->where('name', 'reports.view')->firstOrFail();
        $managerRole->permissions()->detach($reportsView->id);

        $this->app['auth']->forgetGuards();

        $updatedMe = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/auth/me');

        $updatedMe->assertOk();
        $this->assertNotContains('reports.view', $updatedMe->json('user.permissions'));
        $this->assertCount(38, $updatedMe->json('user.permissions'));
    }
}
