<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolePermissionSeeder;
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
            ->assertJsonPath('user.role_label', 'Hotel Manager')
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

        $response->assertUnauthorized()
            ->assertJsonPath('message', 'Invalid email or password.')
            ->assertJsonMissingPath('code');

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

    public function test_malformed_non_scalar_login_inputs_return_422_instead_of_500(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => ['admin@resotel.hotel'],
            'password' => ['secret'],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_aggregate_per_ip_rate_limiter_blocks_password_spraying_with_independent_ip_buckets(): void
    {
        $attackerIp = '203.0.113.50';
        $legitIp = '198.51.100.10';

        // 20 attempts across 20 distinct emails from one IP hit the aggregate per-IP limit on attempt 21
        for ($i = 1; $i <= 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $attackerIp])
                ->postJson('/api/auth/login', [
                    'email' => "spray{$i}@resotel.hotel",
                    'password' => 'WrongPass!1',
                ])
                ->assertUnauthorized();
        }

        $this->withServerVariables(['REMOTE_ADDR' => $attackerIp])
            ->postJson('/api/auth/login', [
                'email' => 'spray21@resotel.hotel',
                'password' => 'WrongPass!1',
            ])
            ->assertTooManyRequests();

        // A different IP remains unaffected
        $validUser = User::factory()->create([
            'email' => 'legit.staff@resotel.hotel',
            'password' => 'ResotelPass!2026',
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => $legitIp])
            ->postJson('/api/auth/login', [
                'email' => $validUser->email,
                'password' => 'ResotelPass!2026',
            ])
            ->assertOk();
    }

    public function test_health_endpoint_enforces_per_ip_rate_limiting(): void
    {
        $ip = '203.0.113.77';

        for ($i = 1; $i <= 60; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->getJson('/api/health')
                ->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->getJson('/api/health')
            ->assertTooManyRequests();

        // Independent IP still succeeds
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->getJson('/api/health')
            ->assertOk();
    }

    public function test_authentication_security_events_are_audited_without_storing_passwords_or_tokens(): void
    {
        $secretPassword = 'UltraSecretPassword!2026';

        $activeUser = User::factory()->create([
            'email' => 'audit.active@resotel.hotel',
            'password' => $secretPassword,
            'is_active' => true,
        ]);

        $inactiveUser = User::factory()->inactive()->create([
            'email' => 'audit.inactive@resotel.hotel',
            'password' => $secretPassword,
        ]);

        // 1) Failed login (wrong password) & nonexistent user produce identical 401 and audit logs with hashed email
        $this->postJson('/api/auth/login', [
            'email' => $activeUser->email,
            'password' => 'WrongSecret!999',
        ])->assertUnauthorized();

        $this->postJson('/api/auth/login', [
            'email' => 'nobody@resotel.hotel',
            'password' => 'WrongSecret!999',
        ])->assertUnauthorized();

        $this->assertSame(2, ActivityLog::query()->where('event', 'auth.login_failed')->count());

        // 2) Inactive-account login rejection returns generic 401 and is audited internally
        $this->postJson('/api/auth/login', [
            'email' => $inactiveUser->email,
            'password' => $secretPassword,
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Invalid email or password.');

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => User::class,
            'subject_id' => $inactiveUser->id,
            'event' => 'auth.login_rejected_inactive',
            'causer_id' => $inactiveUser->id,
        ]);

        // 3) Successful login logged
        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => $activeUser->email,
            'password' => $secretPassword,
        ])->assertOk();

        $plainTextToken = (string) $loginResponse->json('token');

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => User::class,
            'subject_id' => $activeUser->id,
            'event' => 'auth.login_succeeded',
            'causer_id' => $activeUser->id,
        ]);

        // 4) Logout logged
        $this->withHeader('Authorization', 'Bearer '.$plainTextToken)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => User::class,
            'subject_id' => $activeUser->id,
            'event' => 'auth.logout',
            'causer_id' => $activeUser->id,
        ]);

        // 5) Deactivated user token revocation via EnsureUserIsActive logged
        $secondToken = $activeUser->createToken('second-device')->plainTextToken;
        $activeUser->forceFill(['is_active' => false])->save();
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$secondToken)
            ->getJson('/api/auth/me')
            ->assertForbidden();

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => User::class,
            'subject_id' => $activeUser->id,
            'event' => 'auth.token_revoked_inactive',
            'causer_id' => $activeUser->id,
        ]);

        // 6) Verify NO password or bearer token value was persisted anywhere in activity_logs
        $allLogsJson = ActivityLog::query()->get()->toJson();
        $this->assertStringNotContainsString($secretPassword, $allLogsJson);
        $this->assertStringNotContainsString('WrongSecret!999', $allLogsJson);
        $this->assertStringNotContainsString($plainTextToken, $allLogsJson);
        $this->assertStringNotContainsString($secondToken, $allLogsJson);
    }

    public function test_security_response_headers_and_environment_aware_cors_configuration(): void
    {
        // 1) Baseline security headers on API responses (no HSTS on non-HTTPS local/testing)
        $response = $this->getJson('/api/health');
        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
            ->assertHeaderMissing('Strict-Transport-Security');

        // 2) HSTS is emitted on HTTPS production requests only
        $originalEnv = app()->environment();
        app()->detectEnvironment(static fn (): string => 'production');
        try {
            $httpsProdResponse = $this->get('https://api.resotel.test/api/health', ['Accept' => 'application/json']);
            $httpsProdResponse->assertOk()
                ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        } finally {
            app()->detectEnvironment(static fn (): string => (string) $originalEnv);
        }

        // 3) Evaluate config/cors.php defaults across local vs production environments
        $originalAppEnv = getenv('APP_ENV');
        $originalCors = getenv('CORS_ALLOWED_ORIGINS');

        try {
            putenv('CORS_ALLOWED_ORIGINS');
            unset($_ENV['CORS_ALLOWED_ORIGINS'], $_SERVER['CORS_ALLOWED_ORIGINS']);

            putenv('APP_ENV=local');
            $_ENV['APP_ENV'] = 'local';
            $_SERVER['APP_ENV'] = 'local';
            $localCors = require base_path('config/cors.php');
            $this->assertContains('http://localhost:5173', $localCors['allowed_origins']);

            putenv('APP_ENV=production');
            $_ENV['APP_ENV'] = 'production';
            $_SERVER['APP_ENV'] = 'production';
            $prodDefaultCors = require base_path('config/cors.php');
            $this->assertSame([], $prodDefaultCors['allowed_origins']);

            putenv('CORS_ALLOWED_ORIGINS=https://app.example.com');
            $_ENV['CORS_ALLOWED_ORIGINS'] = 'https://app.example.com';
            $_SERVER['CORS_ALLOWED_ORIGINS'] = 'https://app.example.com';
            $prodExplicitCors = require base_path('config/cors.php');
            $this->assertSame(['https://app.example.com'], $prodExplicitCors['allowed_origins']);
        } finally {
            if ($originalAppEnv === false) {
                putenv('APP_ENV');
                unset($_ENV['APP_ENV'], $_SERVER['APP_ENV']);
            } else {
                putenv("APP_ENV={$originalAppEnv}");
                $_ENV['APP_ENV'] = $originalAppEnv;
                $_SERVER['APP_ENV'] = $originalAppEnv;
            }

            if ($originalCors === false) {
                putenv('CORS_ALLOWED_ORIGINS');
                unset($_ENV['CORS_ALLOWED_ORIGINS'], $_SERVER['CORS_ALLOWED_ORIGINS']);
            } else {
                putenv("CORS_ALLOWED_ORIGINS={$originalCors}");
                $_ENV['CORS_ALLOWED_ORIGINS'] = $originalCors;
                $_SERVER['CORS_ALLOWED_ORIGINS'] = $originalCors;
            }
        }
    }

    public function test_sanctum_global_expiration_and_deactivated_account_vs_permission_denied_responses(): void
    {
        $this->seed(RolePermissionSeeder::class);

        // 1) Global Sanctum expiration is bounded (never unlimited)
        $globalExpiration = config('sanctum.expiration');
        $this->assertIsInt($globalExpiration);
        $this->assertGreaterThan(0, $globalExpiration);

        $user = User::factory()->create([
            'email' => 'expiry.staff@resotel.hotel',
            'password' => 'ResotelPass!2026',
            'is_active' => true,
        ]);

        // Token created without explicit expires_at still expires once older than sanctum.expiration
        $unboundedToken = $user->createToken('legacy-token');
        $unboundedToken->accessToken->forceFill([
            'created_at' => now()->subMinutes($globalExpiration + 5),
        ])->save();

        $this->withHeader('Authorization', 'Bearer '.$unboundedToken->plainTextToken)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();

        // 2) Ordinary permission-denied 403 does NOT return account_inactive code and keeps token valid
        $this->app['auth']->forgetGuards();
        $freshToken = $user->createToken('active-device')->plainTextToken;

        $forbiddenPermResponse = $this->withHeader('Authorization', 'Bearer '.$freshToken)
            ->getJson('/api/settings');

        $forbiddenPermResponse->assertForbidden()
            ->assertJsonMissingPath('code');

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'active-device',
        ]);

        // 3) Deactivated user receives 403 with code='account_inactive' and token is revoked
        $user->forceFill(['is_active' => false])->save();
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$freshToken)
            ->getJson('/api/auth/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'account_inactive');

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'active-device',
        ]);
    }
}
