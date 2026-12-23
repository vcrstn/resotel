<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class EnsureUserIsActive
{
    /**
     * Reject API requests belonging to deactivated user accounts.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isActive()) {
            $currentToken = $user->currentAccessToken();
            $tokenId = $currentToken?->getKey();

            $currentToken?->delete();

            try {
                ActivityLog::query()->create([
                    'subject_type' => User::class,
                    'subject_id' => $user->id,
                    'event' => 'auth.token_revoked_inactive',
                    'description' => 'Access token revoked for inactive user account.',
                    'properties' => [
                        'token_id' => $tokenId,
                        'ip_address' => $request->ip(),
                        'path' => $request->path(),
                    ],
                    'causer_id' => $user->id,
                ]);
            } catch (Throwable $e) {
                report($e);
            }

            return response()->json([
                'message' => 'Your account is inactive. Please contact an administrator.',
                'code' => 'account_inactive',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
