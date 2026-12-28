<?php

namespace App\Http\Middleware;

use App\Support\AuthAuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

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

            AuthAuditLogger::record(
                subjectId: $user->id,
                event: 'auth.token_revoked_inactive',
                description: 'Access token revoked for inactive user account.',
                properties: [
                    'token_id' => $tokenId,
                    'path' => $request->path(),
                    'outcome' => 'revoked_inactive',
                ],
                causerId: $user->id,
                request: $request,
            );

            return response()->json([
                'message' => 'Your account is inactive. Please contact an administrator.',
                'code' => 'account_inactive',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
