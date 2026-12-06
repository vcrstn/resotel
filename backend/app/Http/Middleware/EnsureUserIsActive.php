<?php

namespace App\Http\Middleware;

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
            $user->currentAccessToken()?->delete();

            return response()->json([
                'message' => 'Your account is inactive. Please contact an administrator.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
