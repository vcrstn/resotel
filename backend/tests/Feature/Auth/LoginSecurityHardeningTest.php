<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class LoginSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_generic_authentication_error_prevents_account_enumeration(): void
    {
        $activeUser = User::factory()->create([
            'email' => 'active.enum@resotel.hotel',
            'password' => 'ValidPassphrase2026',
            'is_active' => true,
        ]);

        $inactiveUser = User::factory()->inactive()->create([
            'email' => 'inactive.enum@resotel.hotel',
            'password' => 'ValidPassphrase2026',
        ]);

        $nonexistentResponse = $this->postJson('/api/auth/login', [
            'email' => 'does.not.exist@resotel.hotel',
            'password' => 'ValidPassphrase2026',
        ]);

        $wrongPasswordResponse = $this->postJson('/api/auth/login', [
            'email' => $activeUser->email,
            'password' => 'WrongPassphrase2026',
        ]);

        $inactiveResponse = $this->postJson('/api/auth/login', [
            'email' => $inactiveUser->email,
            'password' => 'ValidPassphrase2026',
        ]);

        foreach ([$nonexistentResponse, $wrongPasswordResponse, $inactiveResponse] as $response) {
            $response->assertUnauthorized()
                ->assertExactJson([
                    'message' => 'Invalid email or password.',
                ]);
        }

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_rate_limit_normalizes_email_logs_throttle_event_and_recovers_after_window(): void
    {
        User::factory()->create([
            'email' => 'recover@resotel.hotel',
            'password' => 'StrongPassphrase2026',
            'is_active' => true,
        ]);

        $emailVariants = [
            'recover@resotel.hotel',
            'RECOVER@RESOTEL.HOTEL',
            '  Recover@Resotel.Hotel  ',
            'recover@RESOTEL.hotel',
            '  RECOVER@resotel.hotel ',
        ];

        foreach ($emailVariants as $variant) {
            $this->postJson('/api/auth/login', [
                'email' => $variant,
                'password' => 'WrongPassword123',
            ])->assertUnauthorized();
        }

        $throttled = $this->postJson('/api/auth/login', [
            'email' => 'recover@resotel.hotel',
            'password' => 'StrongPassphrase2026',
        ]);

        $throttled->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonStructure(['message', 'retry_after']);

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => User::class,
            'event' => 'auth.login_throttled',
        ]);

        // After the 1-minute window expires, valid login succeeds cleanly
        $this->travel(61)->seconds();

        $this->postJson('/api/auth/login', [
            'email' => 'recover@resotel.hotel',
            'password' => 'StrongPassphrase2026',
        ])->assertOk()
            ->assertJsonStructure(['token', 'user']);
    }

    public function test_expired_token_and_inactivity_timeout_reject_and_revoke_tokens(): void
    {
        Config::set('resotel.auth.inactivity_timeout_minutes', 60);

        $user = User::factory()->create([
            'email' => 'inactivity@resotel.hotel',
            'password' => 'StrongPassphrase2026',
            'is_active' => true,
        ]);

        // 1) Explicit expires_at in the past is rejected
        $expiredToken = $user->createToken('expired-device', ['*'], now()->subMinute());
        $this->withHeader('Authorization', 'Bearer '.$expiredToken->plainTextToken)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();

        // 2) Active token within inactivity window succeeds
        $this->app['auth']->forgetGuards();
        $activeToken = $user->createToken('desk-terminal', ['*'], now()->addHours(12));
        $this->withHeader('Authorization', 'Bearer '.$activeToken->plainTextToken)
            ->getJson('/api/auth/me')
            ->assertOk();

        // 3) Token idle beyond inactivity_timeout_minutes is rejected, deleted, and audited
        $activeToken->accessToken->forceFill([
            'last_used_at' => now()->subMinutes(61),
        ])->save();

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$activeToken->plainTextToken)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();

        $this->assertNull(PersonalAccessToken::query()->find($activeToken->accessToken->getKey()));
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'event' => 'auth.session_expired_inactivity',
        ]);
    }

    public function test_strong_password_policy_enforces_min_length_passphrases_and_rejects_common_passwords(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $token = $admin->createToken('admin-device')->plainTextToken;

        $weakPasswords = [
            'Short123!',                   // < 12 chars
            'password123456',              // common password
            'Correct Horse Battery Staple', // common passphrase
            'aaaaaaaaaaaa',                // repeated single char
            '            ',                // whitespace only
        ];

        foreach ($weakPasswords as $idx => $weak) {
            $this->withHeader('Authorization', 'Bearer '.$token)
                ->postJson('/api/users', [
                    'name' => 'Weak Test User',
                    'email' => "weak{$idx}@resotel.hotel",
                    'password' => $weak,
                    'password_confirmation' => $weak,
                    'role' => UserRole::FRONT_DESK->value,
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['password']);
        }

        // Long lowercase passphrase (no rigid symbol/number requirement) is accepted and securely hashed
        $passphrase = 'quiet harbor morning breeze';
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/users', [
                'name' => 'Passphrase Staff',
                'email' => 'passphrase.staff@resotel.hotel',
                'password' => $passphrase,
                'password_confirmation' => $passphrase,
                'role' => UserRole::FRONT_DESK->value,
            ])
            ->assertCreated();

        $created = User::query()->where('email', 'passphrase.staff@resotel.hotel')->firstOrFail();
        $this->assertNotSame($passphrase, $created->password);
        $this->assertTrue(Hash::check($passphrase, $created->password));
    }

    public function test_forgot_password_returns_generic_response_and_only_notifies_active_users(): void
    {
        Notification::fake();

        $activeUser = User::factory()->create([
            'email' => 'reset.active@resotel.hotel',
            'is_active' => true,
        ]);

        $inactiveUser = User::factory()->inactive()->create([
            'email' => 'reset.inactive@resotel.hotel',
        ]);

        $expectedMessage = 'If an active account exists for that email address, password reset instructions have been sent.';

        $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@resotel.hotel'])
            ->assertOk()
            ->assertExactJson(['message' => $expectedMessage]);

        $this->postJson('/api/auth/forgot-password', ['email' => $inactiveUser->email])
            ->assertOk()
            ->assertExactJson(['message' => $expectedMessage]);

        $this->postJson('/api/auth/forgot-password', ['email' => '  RESET.ACTIVE@RESOTEL.HOTEL '])
            ->assertOk()
            ->assertExactJson(['message' => $expectedMessage]);

        Notification::assertSentTo($activeUser, ResetPassword::class);
        Notification::assertNotSentTo($inactiveUser, ResetPassword::class);
        $this->assertSame(3, ActivityLog::query()->where('event', 'auth.password_reset_requested')->count());
    }

    public function test_password_reset_enforces_single_use_expiration_and_revokes_existing_sanctum_tokens(): void
    {
        $user = User::factory()->create([
            'email' => 'reset.flow@resotel.hotel',
            'password' => 'OldPassphrase2026!',
            'is_active' => true,
        ]);

        $existingToken1 = $user->createToken('device-1')->plainTextToken;
        $existingToken2 = $user->createToken('device-2')->plainTextToken;
        $this->assertDatabaseCount('personal_access_tokens', 2);

        $resetToken = Password::broker()->createToken($user);
        $newPassword = 'harbor twilight lantern calm';

        // Weak password rejected without consuming valid token
        $this->postJson('/api/auth/reset-password', [
            'token' => $resetToken,
            'email' => $user->email,
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        // Valid reset succeeds and revokes ALL existing Sanctum tokens
        $this->postJson('/api/auth/reset-password', [
            'token' => $resetToken,
            'email' => $user->email,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertTrue(Hash::check($newPassword, $user->fresh()->password));

        // Previously issued tokens are rejected
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$existingToken1)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
        $this->withHeader('Authorization', 'Bearer '.$existingToken2)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();

        // Single-use: replaying the same reset token fails
        $this->postJson('/api/auth/reset-password', [
            'token' => $resetToken,
            'email' => $user->email,
            'password' => 'another valid passphrase here',
            'password_confirmation' => 'another valid passphrase here',
        ])->assertUnprocessable();

        // Expired token fails after 61 minutes
        $expiredResetToken = Password::broker()->createToken($user);
        $this->travel(61)->minutes();

        $this->postJson('/api/auth/reset-password', [
            'token' => $expiredResetToken,
            'email' => $user->email,
            'password' => 'third valid passphrase here',
            'password_confirmation' => 'third valid passphrase here',
        ])->assertUnprocessable();

        // Audit logs recorded reset without exposing plaintext password or reset tokens
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'event' => 'auth.password_reset_completed',
        ]);

        $allLogs = ActivityLog::query()->get()->toJson();
        $this->assertStringNotContainsString($newPassword, $allLogs);
        $this->assertStringNotContainsString($resetToken, $allLogs);
        $this->assertStringNotContainsString($expiredResetToken, $allLogs);
        $this->assertStringNotContainsString($existingToken1, $allLogs);
    }

    public function test_authenticated_password_change_revokes_other_sessions_and_audits_safely(): void
    {
        $oldPassword = 'InitialPassphrase2026!';
        $newPassword = 'UpdatedPassphrase2026!';

        $user = User::factory()->create([
            'email' => 'change.pw@resotel.hotel',
            'password' => $oldPassword,
            'is_active' => true,
        ]);

        $currentToken = $user->createToken('current-browser')->plainTextToken;
        $otherToken = $user->createToken('old-tablet')->plainTextToken;

        // Wrong current password rejected
        $this->withHeader('Authorization', 'Bearer '.$currentToken)
            ->postJson('/api/auth/password', [
                'current_password' => 'WrongCurrentPassphrase',
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);

        // Valid password change revokes other device tokens while keeping current session
        $this->withHeader('Authorization', 'Bearer '.$currentToken)
            ->postJson('/api/auth/password', [
                'current_password' => $oldPassword,
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ])
            ->assertOk()
            ->assertJsonPath('revoked_sessions_count', 1);

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertTrue(Hash::check($newPassword, $user->fresh()->password));

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$otherToken)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$currentToken)
            ->getJson('/api/auth/me')
            ->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'event' => 'auth.password_changed',
        ]);

        $allLogs = ActivityLog::query()->get()->toJson();
        $this->assertStringNotContainsString($oldPassword, $allLogs);
        $this->assertStringNotContainsString($newPassword, $allLogs);
        $this->assertStringNotContainsString($currentToken, $allLogs);
        $this->assertStringNotContainsString($otherToken, $allLogs);
    }

    public function test_forgot_password_handles_mail_transport_exception_without_leaking_account_existence(): void
    {
        $activeUser = User::factory()->create([
            'email' => 'smtp.fail@resotel.hotel',
            'is_active' => true,
        ]);

        Password::shouldReceive('broker->sendResetLink')
            ->once()
            ->with(['email' => $activeUser->email])
            ->andThrow(new TransportException('Simulated SMTP connection failure'));

        $expectedMessage = 'If an active account exists for that email address, password reset instructions have been sent.';

        $activeResponse = $this->postJson('/api/auth/forgot-password', [
            'email' => $activeUser->email,
        ]);

        $nonexistentResponse = $this->postJson('/api/auth/forgot-password', [
            'email' => 'missing.smtp@resotel.hotel',
        ]);

        $activeResponse->assertOk()->assertExactJson(['message' => $expectedMessage]);
        $nonexistentResponse->assertOk()->assertExactJson(['message' => $expectedMessage]);

        $log = ActivityLog::query()
            ->where('subject_id', $activeUser->id)
            ->where('event', 'auth.password_reset_requested')
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('delivery_failed', $log->properties['outcome'] ?? null);
    }

    public function test_cors_exposes_retry_after_and_password_reset_endpoints_enforce_rate_limiting(): void
    {
        Notification::fake();

        $this->assertContains('Retry-After', config('cors.exposed_headers', []));

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/forgot-password', [
                'email' => 'throttle.reset@resotel.hotel',
            ])->assertOk();
        }

        $this->postJson('/api/auth/forgot-password', [
            'email' => 'throttle.reset@resotel.hotel',
        ])->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonStructure(['message', 'retry_after']);
    }

    public function test_inactivity_timeout_can_be_disabled_via_configuration(): void
    {
        Config::set('resotel.auth.inactivity_timeout_minutes', 0);

        $user = User::factory()->create([
            'email' => 'no.inactivity@resotel.hotel',
            'password' => 'StrongPassphrase2026',
            'is_active' => true,
        ]);

        $token = $user->createToken('long-terminal', ['*'], now()->addHours(12));
        $token->accessToken->forceFill([
            'last_used_at' => now()->subHours(5),
        ])->save();

        $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
            ->getJson('/api/auth/me')
            ->assertOk();
    }

    public function test_login_rate_limiter_isolates_ips_matches_retry_after_and_counts_successful_logins(): void
    {
        $user = User::factory()->create([
            'email' => 'isolated.rl@resotel.hotel',
            'password' => 'StrongPassphrase2026',
            'is_active' => true,
        ]);

        $ipA = '203.0.113.10';
        $ipB = '198.51.100.20';

        // 1) First 5 failed attempts from IP A decrement remaining from 4 -> 0
        for ($i = 0; $i < 5; $i++) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => $ipA])
                ->postJson('/api/auth/login', [
                    'email' => '  ISOLATED.RL@RESOTEL.HOTEL  ',
                    'password' => 'WrongPassword123!',
                ]);

            $response->assertUnauthorized()
                ->assertExactJson(['message' => 'Invalid email or password.'])
                ->assertHeader('X-RateLimit-Limit', '5')
                ->assertHeader('X-RateLimit-Remaining', (string) (4 - $i));
        }

        // 2) 6th attempt from IP A returns 429 with matching Retry-After header and JSON retry_after
        $blocked = $this->withServerVariables(['REMOTE_ADDR' => $ipA])
            ->postJson('/api/auth/login', [
                'email' => $user->email,
                'password' => 'StrongPassphrase2026',
            ]);

        $blocked->assertTooManyRequests()
            ->assertHeader('Retry-After');

        $headerRetryAfter = (int) $blocked->headers->get('Retry-After');
        $jsonRetryAfter = (int) $blocked->json('retry_after');
        $this->assertGreaterThan(0, $headerRetryAfter);
        $this->assertSame($headerRetryAfter, $jsonRetryAfter);

        // 3) Different IP (IP B) does NOT share IP A's email/IP limiter and counts successful logins consistently
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $ipB])
                ->postJson('/api/auth/login', [
                    'email' => $user->email,
                    'password' => 'StrongPassphrase2026',
                ])
                ->assertOk()
                ->assertHeader('X-RateLimit-Remaining', (string) (4 - $i));
        }

        // 6th attempt from IP B (even with valid credentials) is blocked at 429
        $this->withServerVariables(['REMOTE_ADDR' => $ipB])
            ->postJson('/api/auth/login', [
                'email' => $user->email,
                'password' => 'StrongPassphrase2026',
            ])
            ->assertTooManyRequests();
    }

    public function test_login_ip_wide_limit_blocks_21st_attempt_independently_of_email_limit(): void
    {
        $attackerIp = '203.0.113.99';
        $otherIp = '198.51.100.99';

        for ($i = 1; $i <= 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $attackerIp])
                ->postJson('/api/auth/login', [
                    'email' => "ipwide{$i}@resotel.hotel",
                    'password' => 'WrongPassword123!',
                ])
                ->assertUnauthorized();
        }

        $this->withServerVariables(['REMOTE_ADDR' => $attackerIp])
            ->postJson('/api/auth/login', [
                'email' => 'ipwide21@resotel.hotel',
                'password' => 'WrongPassword123!',
            ])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonStructure(['message', 'retry_after']);

        // Unrelated IP remains unaffected
        $this->withServerVariables(['REMOTE_ADDR' => $otherIp])
            ->postJson('/api/auth/login', [
                'email' => 'ipwide21@resotel.hotel',
                'password' => 'WrongPassword123!',
            ])
            ->assertUnauthorized();
    }

    public function test_login_rate_limiter_stays_consistent_across_rotating_cloudflare_and_render_proxy_hops(): void
    {
        $realClientIp = '203.0.113.42';
        $renderIngressIp = '10.20.30.40';
        $rotatingCloudflareEdges = [
            '172.70.10.1',
            '162.158.50.2',
            '108.162.215.3',
            '104.24.10.4',
            '172.70.10.5',
            '162.158.50.6',
        ];

        for ($i = 0; $i < 5; $i++) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => $renderIngressIp])
                ->withHeaders([
                    'X-Forwarded-For' => "{$realClientIp}, {$rotatingCloudflareEdges[$i]}",
                    'X-Forwarded-Proto' => 'https',
                ])
                ->postJson('/api/auth/login', [
                    'email' => 'render.proxy@resotel.hotel',
                    'password' => 'WrongPassword123!',
                ]);

            $response->assertUnauthorized()
                ->assertHeader('X-RateLimit-Limit', '5')
                ->assertHeader('X-RateLimit-Remaining', (string) (4 - $i));
        }

        // 6th attempt via yet another Cloudflare edge IP hits the same real-client bucket -> 429
        $blocked = $this->withServerVariables(['REMOTE_ADDR' => $renderIngressIp])
            ->withHeaders([
                'X-Forwarded-For' => "{$realClientIp}, {$rotatingCloudflareEdges[5]}",
                'X-Forwarded-Proto' => 'https',
            ])
            ->postJson('/api/auth/login', [
                'email' => 'render.proxy@resotel.hotel',
                'password' => 'WrongPassword123!',
            ]);

        $blocked->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonStructure(['message', 'retry_after']);

        $this->assertSame(
            (int) $blocked->headers->get('Retry-After'),
            (int) $blocked->json('retry_after')
        );
    }

    public function test_spoofed_client_forwarded_headers_cannot_bypass_login_rate_limiter_and_distinct_clients_stay_isolated(): void
    {
        $renderIngressIp = '10.20.30.40';
        $cloudflareEdgeIp = '172.70.10.1';
        $attackerRealIp = '203.0.113.55';
        $legitClientIp = '198.51.100.60';

        // Attacker rotates leftmost spoofed X-Forwarded-For and CF-Connecting-IP on every request
        for ($i = 0; $i < 5; $i++) {
            $spoofedIp = '192.0.2.'.(10 + $i);

            $this->withServerVariables(['REMOTE_ADDR' => $renderIngressIp])
                ->withHeaders([
                    'X-Forwarded-For' => "{$spoofedIp}, {$attackerRealIp}, {$cloudflareEdgeIp}",
                    'CF-Connecting-IP' => $spoofedIp,
                    'True-Client-IP' => $spoofedIp,
                ])
                ->postJson('/api/auth/login', [
                    'email' => 'spoof.target@resotel.hotel',
                    'password' => 'WrongPassword123!',
                ])
                ->assertUnauthorized()
                ->assertHeader('X-RateLimit-Remaining', (string) (4 - $i));
        }

        // 6th attempt with another spoofed IP still resolves to attackerRealIp -> 429
        $this->withServerVariables(['REMOTE_ADDR' => $renderIngressIp])
            ->withHeaders([
                'X-Forwarded-For' => "192.0.2.99, {$attackerRealIp}, {$cloudflareEdgeIp}",
                'CF-Connecting-IP' => '192.0.2.99',
                'True-Client-IP' => '192.0.2.99',
            ])
            ->postJson('/api/auth/login', [
                'email' => 'spoof.target@resotel.hotel',
                'password' => 'WrongPassword123!',
            ])
            ->assertTooManyRequests();

        // Legitimate client behind the exact same Cloudflare edge IP & Render ingress is unaffected
        $this->withServerVariables(['REMOTE_ADDR' => $renderIngressIp])
            ->withHeaders([
                'X-Forwarded-For' => "{$legitClientIp}, {$cloudflareEdgeIp}",
            ])
            ->postJson('/api/auth/login', [
                'email' => 'spoof.target@resotel.hotel',
                'password' => 'WrongPassword123!',
            ])
            ->assertUnauthorized()
            ->assertHeader('X-RateLimit-Remaining', '4');
    }
}
