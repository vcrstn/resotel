<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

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

            return [
                Limit::perMinute(5)->by('login-account:'.hash('sha256', $email.'|'.$ip)),
                Limit::perMinute(20)->by('login-ip:'.$ip),
            ];
        });

        RateLimiter::for('public-inquiries', function (Request $request): Limit {
            return Limit::perMinute(5)->by((string) $request->ip());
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
