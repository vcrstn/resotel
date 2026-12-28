<?php

namespace Tests\Feature\Users;

use App\Enums\EmploymentStatus;
use App\Enums\StaffDepartment;
use App\Enums\UserRole;
use App\Http\Controllers\Api\UserController;
use App\Http\Requests\Users\StoreUserRequest;
use App\Models\ActivityLog;
use App\Models\StaffProfile;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_admin_can_create_manager_and_front_desk_accounts_and_they_can_authenticate(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $managerPassword = 'ManagerPass!2026';
        $managerResponse = $this->postJson('/api/users', [
            'name' => '  Elena Mendoza  ',
            'email' => '  ELENA.MANAGER@RESOTEL.HOTEL  ',
            'password' => $managerPassword,
            'password_confirmation' => $managerPassword,
            'role' => 'MANAGER',
        ]);

        $managerResponse->assertCreated()
            ->assertJsonPath('data.name', 'Elena Mendoza')
            ->assertJsonPath('data.email', 'elena.manager@resotel.hotel')
            ->assertJsonPath('data.role', UserRole::MANAGER->value)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('staff_profile_id', null)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');

        $this->assertStringNotContainsString($managerPassword, (string) $managerResponse->getContent());

        $createdManager = User::query()->where('email', 'elena.manager@resotel.hotel')->firstOrFail();
        $this->assertNotNull($createdManager->email_verified_at);
        $this->assertNotSame($managerPassword, $createdManager->password);
        $this->assertTrue(Hash::check($managerPassword, $createdManager->password));

        // Create Front Desk account
        $frontDeskPassword = 'FrontDeskPass!2026';
        $fdResponse = $this->postJson('/api/users', [
            'name' => 'Marco Reyes',
            'email' => 'marco.desk@resotel.hotel',
            'password' => $frontDeskPassword,
            'password_confirmation' => $frontDeskPassword,
            'role' => UserRole::FRONT_DESK->value,
        ]);

        $fdResponse->assertCreated()
            ->assertJsonPath('data.email', 'marco.desk@resotel.hotel')
            ->assertJsonPath('data.role', UserRole::FRONT_DESK->value)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonMissingPath('data.password');

        $this->assertStringNotContainsString($frontDeskPassword, (string) $fdResponse->getContent());

        // Verify both newly created accounts can authenticate with assigned credentials & RBAC permissions
        $this->app->make('auth')->forgetGuards();
        $managerLogin = $this->postJson('/api/auth/login', [
            'email' => 'elena.manager@resotel.hotel',
            'password' => $managerPassword,
        ])->assertOk()
            ->assertJsonPath('user.role', UserRole::MANAGER->value);
        $this->assertCount(40, $managerLogin->json('user.permissions'));

        $this->app->make('auth')->forgetGuards();
        $fdLogin = $this->postJson('/api/auth/login', [
            'email' => 'marco.desk@resotel.hotel',
            'password' => $frontDeskPassword,
        ])->assertOk()
            ->assertJsonPath('user.role', UserRole::FRONT_DESK->value);
        $this->assertCount(25, $fdLogin->json('user.permissions'));

        // ActivityLog recorded both creations without exposing any password or password hash
        $logs = ActivityLog::query()
            ->where('subject_type', User::class)
            ->where('event', 'created')
            ->get();

        $this->assertCount(2, $logs);
        $logsJson = $logs->toJson();
        $this->assertStringNotContainsString($managerPassword, $logsJson);
        $this->assertStringNotContainsString($frontDeskPassword, $logsJson);
        $this->assertStringNotContainsString($createdManager->password, $logsJson);
    }

    public function test_admin_cannot_create_another_admin_account_or_assign_invalid_roles(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        foreach (['admin', 'ADMIN', ' Admin ', 'housekeeping', 'superadmin'] as $disallowedRole) {
            $this->postJson('/api/users', [
                'name' => 'Blocked Role User',
                'email' => 'blocked.'.md5($disallowedRole).'@resotel.hotel',
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
                'role' => $disallowedRole,
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['role']);
        }

        $this->assertDatabaseCount('users', 1);
    }

    public function test_unauthenticated_inactive_manager_and_front_desk_cannot_create_accounts(): void
    {
        $payload = [
            'name' => 'Unauthorized Attempt',
            'email' => 'unauth.attempt@resotel.hotel',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'role' => UserRole::FRONT_DESK->value,
        ];

        // Unauthenticated -> 401
        $this->postJson('/api/users', $payload)->assertUnauthorized();

        // Manager -> 403
        $manager = User::factory()->manager()->create();
        Sanctum::actingAs($manager);
        $this->postJson('/api/users', $payload)->assertForbidden();

        // Front Desk -> 403
        $frontDesk = User::factory()->create();
        Sanctum::actingAs($frontDesk);
        $this->postJson('/api/users', $payload)->assertForbidden();

        // Inactive Admin -> 403 account_inactive
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        Sanctum::actingAs($inactiveAdmin);
        $this->postJson('/api/users', $payload)
            ->assertForbidden()
            ->assertJsonPath('code', 'account_inactive');

        $this->assertDatabaseMissing('users', ['email' => 'unauth.attempt@resotel.hotel']);
    }

    public function test_validation_rejects_duplicate_email_and_weak_or_unconfirmed_passwords(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'existing@resotel.hotel']);
        Sanctum::actingAs($admin);

        // Duplicate email (case-insensitive normalization)
        $this->postJson('/api/users', [
            'name' => 'Duplicate Email',
            'email' => '  EXISTING@RESOTEL.HOTEL ',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'role' => UserRole::FRONT_DESK->value,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        // Weak passwords & mismatched confirmation (12-char min, rejects common/repeated passwords)
        $weakCases = [
            ['password' => 'Short123!A', 'password_confirmation' => 'Short123!A'], // < 12 chars
            ['password' => 'password123456', 'password_confirmation' => 'password123456'], // common password
            ['password' => 'aaaaaaaaaaaa', 'password_confirmation' => 'aaaaaaaaaaaa'], // repeated characters
            ['password' => '            ', 'password_confirmation' => '            '], // whitespace only
            ['password' => 'StrongPassphrase2026!', 'password_confirmation' => 'MismatchPassphrase2026!'], // confirmation mismatch
        ];

        foreach ($weakCases as $idx => $creds) {
            $this->postJson('/api/users', [
                'name' => 'Weak Password Test',
                'email' => "weak{$idx}@resotel.hotel",
                'password' => $creds['password'],
                'password_confirmation' => $creds['password_confirmation'],
                'role' => UserRole::FRONT_DESK->value,
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['password']);
        }

        $this->assertDatabaseCount('users', 1);
    }

    public function test_admin_can_link_eligible_staff_profile_and_rejects_ineligible_or_linked_profiles(): void
    {
        $admin = User::factory()->admin()->create();
        $existingUser = User::factory()->create();

        $eligibleProfile = StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-3001',
            'first_name' => 'Carla',
            'last_name' => 'Santos',
            'department' => StaffDepartment::FRONT_OFFICE,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $hkProfile = StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-3002',
            'first_name' => 'Rosa',
            'last_name' => 'Mendoza',
            'department' => StaffDepartment::HOUSEKEEPING,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $maintProfile = StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-3003',
            'first_name' => 'Mario',
            'last_name' => 'Dela Cruz',
            'department' => StaffDepartment::MAINTENANCE,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $alreadyLinkedProfile = StaffProfile::query()->create([
            'user_id' => $existingUser->id,
            'employee_number' => 'EMP-3004',
            'first_name' => 'Linked',
            'last_name' => 'Staff',
            'department' => StaffDepartment::MANAGEMENT,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $archivedProfile = StaffProfile::query()->create([
            'user_id' => null,
            'employee_number' => 'EMP-3005',
            'first_name' => 'Archived',
            'last_name' => 'Staff',
            'department' => StaffDepartment::FRONT_OFFICE,
            'employment_status' => EmploymentStatus::TERMINATED,
        ]);
        $archivedProfile->delete();

        Sanctum::actingAs($admin);

        // Reject Housekeeping, Maintenance, Already Linked, and Soft-Deleted profiles (no User created)
        foreach ([$hkProfile, $maintProfile, $alreadyLinkedProfile, $archivedProfile] as $idx => $ineligible) {
            $this->postJson('/api/users', [
                'name' => 'Ineligible Link User',
                'email' => "ineligible{$idx}@resotel.hotel",
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
                'role' => UserRole::FRONT_DESK->value,
                'staff_profile_id' => $ineligible->id,
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['staff_profile_id']);
        }

        $this->assertDatabaseCount('users', 2);

        // Link eligible Front Office profile atomically
        $response = $this->postJson('/api/users', [
            'name' => 'Carla Santos',
            'email' => 'carla.santos@resotel.hotel',
            'password' => 'CarlaPass123!',
            'password_confirmation' => 'CarlaPass123!',
            'role' => UserRole::FRONT_DESK->value,
            'staff_profile_id' => $eligibleProfile->id,
            'is_active' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.email', 'carla.santos@resotel.hotel')
            ->assertJsonPath('staff_profile_id', $eligibleProfile->id);

        $createdUserId = (int) $response->json('data.id');
        $eligibleProfile->refresh();
        $this->assertSame($createdUserId, $eligibleProfile->user_id);

        $log = ActivityLog::query()
            ->where('subject_type', User::class)
            ->where('subject_id', $createdUserId)
            ->where('event', 'created')
            ->firstOrFail();

        $this->assertSame($admin->id, $log->causer_id);
        $this->assertSame(UserRole::FRONT_DESK->value, $log->properties['role'] ?? null);
        $this->assertTrue((bool) ($log->properties['is_active'] ?? false));
        $this->assertSame($eligibleProfile->id, $log->properties['staff_profile_id'] ?? null);
        $this->assertStringNotContainsString('CarlaPass123!', json_encode($log->properties));

        // Attempting to link the same profile again is rejected
        $this->postJson('/api/users', [
            'name' => 'Second User',
            'email' => 'second.user@resotel.hotel',
            'password' => 'SecondPass123!',
            'password_confirmation' => 'SecondPass123!',
            'role' => UserRole::MANAGER->value,
            'staff_profile_id' => $eligibleProfile->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['staff_profile_id']);

        $this->assertDatabaseMissing('users', ['email' => 'second.user@resotel.hotel']);
    }

    public function test_transactional_lock_prevents_linking_profile_if_linked_after_validation(): void
    {
        $admin = User::factory()->admin()->create();
        $existingUser = User::factory()->create();

        $alreadyLinked = StaffProfile::query()->create([
            'user_id' => $existingUser->id,
            'employee_number' => 'EMP-4001',
            'first_name' => 'Race',
            'last_name' => 'Target',
            'department' => StaffDepartment::MANAGEMENT,
            'employment_status' => EmploymentStatus::ACTIVE,
        ]);

        $usersBefore = User::query()->count();
        $logsBefore = ActivityLog::query()->count();

        // Simulate post-FormRequest race by invoking UserController::store directly with pre-validated payload
        $mockRequest = new class($admin, $alreadyLinked->id) extends StoreUserRequest
        {
            public function __construct(
                private readonly User $actor,
                private readonly int $profileId,
            ) {
                parent::__construct();
            }

            public function user($guard = null): User
            {
                return $this->actor;
            }

            public function validated($key = null, $default = null): array
            {
                return [
                    'name' => 'Race User',
                    'email' => 'race.user@resotel.hotel',
                    'password' => 'RacePass123!',
                    'role' => UserRole::MANAGER->value,
                    'is_active' => true,
                    'staff_profile_id' => $this->profileId,
                ];
            }
        };

        try {
            app(UserController::class)->store($mockRequest);
            $this->fail('Expected ValidationException when locked profile is already linked.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('staff_profile_id', $e->errors());
        }

        // Transaction rolled back cleanly: no orphaned User or ActivityLog created
        $this->assertSame($usersBefore, User::query()->count());
        $this->assertSame($logsBefore, ActivityLog::query()->count());
        $this->assertSame($existingUser->id, $alreadyLinked->fresh()->user_id);
    }
}
