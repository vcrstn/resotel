<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_ok(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertJson([
                'status' => 'ok',
                'service' => 'resotel-api',
                'database' => 'connected',
            ]);
    }

    public function test_user_can_login_with_valid_credentials_and_receives_sanctum_token(): void
    {
        $user = User::factory()->manager()->create([
            'name' => 'Elena Reyes',
            'email' => 'elena@resotel.hotel',
            'password' => 'ResotelPass!2026',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => '  ELENA@RESOTEL.HOTEL ',
            'password' => 'ResotelPass!2026',
            'remember_me' => false,
            'device_name' => 'Resotel Web Test',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'message',
                'token',
                'token_type',
                'expires_at',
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
            ])
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', 'elena@resotel.hotel')
            ->assertJsonPath('user.role', UserRole::MANAGER->value)
            ->assertJsonPath('user.role_label', 'Front Desk Manager')
            ->assertJsonPath('user.is_active', true);

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertNotNull($user->fresh()->last_login_at);

        $tokenRecord = PersonalAccessToken::query()->first();
        $this->assertNotNull($tokenRecord?->expires_at);
        $this->assertTrue($tokenRecord->expires_at->lessThanOrEqualTo(now()->addMinutes(1441)));
    }

    public function test_login_with_remember_me_issues_longer_lived_token(): void
    {
        User::factory()->create([
            'email' => 'staff@resotel.hotel',
            'password' => 'ResotelPass!2026',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'staff@resotel.hotel',
            'password' => 'ResotelPass!2026',
            'remember_me' => true,
        ]);

        $response->assertOk();

        $expiresAt = Carbon::parse($response->json('expires_at'));
        $this->assertTrue($expiresAt->greaterThan(now()->addDays(29)));
    }

    public function test_login_fails_with_invalid_password(): void
    {
        User::factory()->create([
            'email' => 'admin@resotel.hotel',
            'password' => 'CorrectPassword!1',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin@resotel.hotel',
            'password' => 'WrongPassword!1',
        ]);

        $response->assertUnauthorized()
            ->assertJsonPath('message', 'Invalid email or password.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_fails_with_nonexistent_email(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'missing@resotel.hotel',
            'password' => 'AnyPassword!1',
        ]);

        $response->assertUnauthorized()
            ->assertJsonPath('message', 'Invalid email or password.');
    }

    public function test_login_requires_valid_email_and_password(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'not-an-email',
            'password' => '',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->inactive()->create([
            'email' => 'inactive@resotel.hotel',
            'password' => 'ResotelPass!2026',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'inactive@resotel.hotel',
            'password' => 'ResotelPass!2026',
        ]);

        $response->assertForbidden()
            ->assertJsonPath('message', 'Your account is inactive. Please contact an administrator.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_authenticated_user_can_fetch_profile_via_me_endpoint(): void
    {
        $user = User::factory()->admin()->create([
            'name' => 'Admin User',
            'email' => 'admin@resotel.hotel',
            'password' => 'ResotelPass!2026',
        ]);

        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => 'admin@resotel.hotel',
            'password' => 'ResotelPass!2026',
        ]);

        $token = $loginResponse->json('token');

        $meResponse = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/auth/me');

        $meResponse->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', 'admin@resotel.hotel')
            ->assertJsonPath('user.role', UserRole::ADMIN->value)
            ->assertJsonPath('user.role_label', 'System Admin');
    }

    public function test_unauthenticated_request_to_me_returns_json_401(): void
    {
        $response = $this->get('/api/auth/me');

        $response->assertUnauthorized()
            ->assertJsonStructure(['message']);
    }

    public function test_deactivated_user_token_is_rejected_and_revoked_on_me_endpoint(): void
    {
        $user = User::factory()->create([
            'email' => 'frontdesk@resotel.hotel',
            'password' => 'ResotelPass!2026',
            'is_active' => true,
        ]);

        $token = $user->createToken('test-device')->plainTextToken;

        $user->forceFill(['is_active' => false])->save();

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/auth/me');

        $response->assertForbidden()
            ->assertJsonPath('message', 'Your account is inactive. Please contact an administrator.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_authenticated_user_can_logout_and_token_is_revoked(): void
    {
        $user = User::factory()->create([
            'email' => 'checkout@resotel.hotel',
            'password' => 'ResotelPass!2026',
        ]);

        $token = $user->createToken('test-device')->plainTextToken;

        $logoutResponse = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/auth/logout');

        $logoutResponse->assertOk()
            ->assertJsonPath('message', 'Signed out successfully.');

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_login_endpoint_is_rate_limited_after_repeated_failures(): void
    {
        User::factory()->create([
            'email' => 'throttle@resotel.hotel',
            'password' => 'ResotelPass!2026',
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/login', [
                'email' => 'throttle@resotel.hotel',
                'password' => 'WrongPassword',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', [
            'email' => 'throttle@resotel.hotel',
            'password' => 'WrongPassword',
        ])->assertStatus(429);
    }

    public function test_admin_user_seeder_seeds_admin_account_idempotently(): void
    {
        Config::set('resotel.admin.name', 'Seeded Admin');
        Config::set('resotel.admin.email', 'seeded-admin@resotel.hotel');
        Config::set('resotel.admin.password', 'StrongSeedPass!2026');

        $this->seed(AdminUserSeeder::class);
        $this->seed(AdminUserSeeder::class);

        $this->assertDatabaseCount('users', 1);

        $admin = User::query()->where('email', 'seeded-admin@resotel.hotel')->first();

        $this->assertNotNull($admin);
        $this->assertSame('Seeded Admin', $admin->name);
        $this->assertSame(UserRole::ADMIN, $admin->role);
        $this->assertTrue($admin->isActive());
        $this->assertTrue(Hash::check('StrongSeedPass!2026', $admin->password));
    }
}
