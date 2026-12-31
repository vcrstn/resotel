<?php

namespace App\Providers;

use App\Models\User;
use App\Support\AuthAuditLogger;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $rawEmail = $request->input('email');
            $email = is_string($rawEmail) ? strtolower(trim($rawEmail)) : '';
            $ip = (string) $request->ip();

            $throttleResponse = static function (Request $req, array $headers) use ($email): JsonResponse {
                $retryAfter = (int) ($headers['Retry-After'] ?? 60);

                AuthAuditLogger::record(
                    subjectId: 0,
                    event: 'auth.login_throttled',
                    description: 'Login attempt throttled after exceeding rate limit.',
                    properties: [
                        'email_hash' => $email !== '' ? AuthAuditLogger::hashIdentifier($email) : null,
                        'retry_after' => $retryAfter,
                        'outcome' => 'throttled',
                    ],
                    causerId: null,
                    request: $req,
                );

                return response()->json([
                    'message' => 'Too many login attempts. Please wait before trying again.',
                    'retry_after' => $retryAfter,
                ], Response::HTTP_TOO_MANY_REQUESTS, $headers);
            };

            return [
                Limit::perMinute(5)
                    ->by('login-account:'.hash('sha256', $email.'|'.$ip))
                    ->response($throttleResponse),
                Limit::perMinute(20)
                    ->by('login-ip:'.$ip)
                    ->response($throttleResponse),
            ];
        });

        RateLimiter::for('password-reset', function (Request $request): array {
            $rawEmail = $request->input('email');
            $email = is_string($rawEmail) ? strtolower(trim($rawEmail)) : '';
            $ip = (string) $request->ip();

            $resetThrottleResponse = static function (Request $req, array $headers): JsonResponse {
                $retryAfter = (int) ($headers['Retry-After'] ?? 60);

                return response()->json([
                    'message' => 'Too many password reset attempts. Please wait before trying again.',
                    'retry_after' => $retryAfter,
                ], Response::HTTP_TOO_MANY_REQUESTS, $headers);
            };

            return [
                Limit::perMinute(5)
                    ->by('password-reset-account:'.hash('sha256', $email.'|'.$ip))
                    ->response($resetThrottleResponse),
                Limit::perMinute(15)
                    ->by('password-reset-ip:'.$ip)
                    ->response($resetThrottleResponse),
            ];
        });

        ResetPassword::createUrlUsing(static function (User $user, string $token): string {
            $frontendUrl = (string) config('resotel.auth.frontend_url', 'http://localhost:5173');

            return $frontendUrl.'/login?reset_token='.urlencode($token).'&email='.urlencode($user->getEmailForPasswordReset());
        });

        Sanctum::authenticateAccessTokensUsing(static function ($accessToken, bool $isValid): bool {
            if (! $isValid || ! $accessToken instanceof PersonalAccessToken) {
                return $isValid;
            }

            $inactivityMinutes = (int) config('resotel.auth.inactivity_timeout_minutes', 120);
            if ($inactivityMinutes <= 0) {
                return true;
            }

            $lastActivity = $accessToken->last_used_at ?? $accessToken->created_at;
            if ($lastActivity && $lastActivity->lte(now()->subMinutes($inactivityMinutes))) {
                $tokenId = $accessToken->getKey();
                $userId = (int) $accessToken->tokenable_id;

                $accessToken->delete();

                AuthAuditLogger::record(
                    subjectId: $userId,
                    event: 'auth.session_expired_inactivity',
                    description: 'Access token expired due to session inactivity.',
                    properties: [
                        'token_id' => $tokenId,
                        'inactivity_timeout_minutes' => $inactivityMinutes,
                        'outcome' => 'expired_inactivity',
                    ],
                    causerId: $userId,
                    request: request(),
                );

                return false;
            }

            return true;
        });

        RateLimiter::for('public-inquiries', function (Request $request): Limit {
            return Limit::perMinute(5)->by((string) $request->ip());
        });

        RateLimiter::for('public-branding', function (Request $request): Limit {
            return Limit::perMinute(120)->by('branding:'.(string) $request->ip());
        });

        RateLimiter::for('health', function (Request $request): Limit {
            return Limit::perMinute(60)->by('health:'.(string) $request->ip());
        });

        RateLimiter::for('report-exports', function (Request $request): Limit {
            $actorKey = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(10)->by('report-export:'.(string) $actorKey);
        });

        Gate::before(function (User $user, string $ability, array $arguments = []): ?bool {
            if ($arguments === [] && str_contains($ability, '.')) {
                return $user->hasPermission($ability);
            }

            return null;
        });
    }
}
