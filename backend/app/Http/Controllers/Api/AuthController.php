<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\AuthAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    /**
     * Precomputed 12-round bcrypt dummy hash used when an email does not exist
     * so failed login attempts execute comparable password-verification work.
     */
    private const DUMMY_PASSWORD_HASH = '$2y$12$yzLIj.vjyfA07.QSX/AuM.NDeambuyNFy7juBcYKgeQnbioRIQ302';

    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::query()
            ->where('email', $validated['email'])
            ->first();

        $passwordMatches = $user
            ? Hash::check($validated['password'], $user->password)
            : (Hash::check($validated['password'], self::DUMMY_PASSWORD_HASH) && false);

        if (! $user || ! $passwordMatches) {
            AuthAuditLogger::record(
                subjectId: $user?->id ?? 0,
                event: 'auth.login_failed',
                description: 'Failed login attempt.',
                properties: [
                    'email_hash' => AuthAuditLogger::hashIdentifier($validated['email']),
                    'outcome' => 'failed',
                ],
                causerId: null,
                request: $request,
            );

            return response()->json([
                'message' => 'Invalid email or password.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (! $user->isActive()) {
            AuthAuditLogger::record(
                subjectId: $user->id,
                event: 'auth.login_rejected_inactive',
                description: 'Login rejected for inactive user account.',
                properties: [
                    'email_hash' => AuthAuditLogger::hashIdentifier($validated['email']),
                    'outcome' => 'rejected_inactive',
                ],
                causerId: $user->id,
                request: $request,
            );

            return response()->json([
                'message' => 'Invalid email or password.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $rememberMe = (bool) ($validated['remember_me'] ?? false);
        $ttlMinutes = $rememberMe
            ? (int) config('resotel.auth.remember_token_ttl_minutes', 43200)
            : (int) config('resotel.auth.default_token_ttl_minutes', 1440);
        $expiresAt = now()->addMinutes($ttlMinutes);

        $rawDeviceName = trim((string) ($validated['device_name'] ?? $request->userAgent() ?? 'resotel-web'));
        $deviceName = $rawDeviceName !== '' ? mb_substr($rawDeviceName, 0, 255) : 'resotel-web';

        $token = $user->createToken($deviceName, ['*'], $expiresAt);

        $user->forceFill([
            'last_login_at' => now(),
        ])->save();

        AuthAuditLogger::record(
            subjectId: $user->id,
            event: 'auth.login_succeeded',
            description: 'User authenticated successfully.',
            properties: [
                'device_name' => $deviceName,
                'remember_me' => $rememberMe,
                'token_id' => $token->accessToken->getKey(),
                'token_expires_at' => $expiresAt->toIso8601String(),
                'outcome' => 'succeeded',
            ],
            causerId: $user->id,
            request: $request,
        );

        $user->loadMissing('roleDefinition.permissions');

        return response()->json([
            'message' => 'Authenticated successfully.',
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => new UserResource($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->loadMissing('roleDefinition.permissions');

        return response()->json([
            'user' => new UserResource($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentToken = $user?->currentAccessToken();
        $tokenId = $currentToken?->getKey();

        $currentToken?->delete();

        if ($user) {
            AuthAuditLogger::record(
                subjectId: $user->id,
                event: 'auth.logout',
                description: 'User signed out and revoked access token.',
                properties: [
                    'token_id' => $tokenId,
                    'outcome' => 'succeeded',
                ],
                causerId: $user->id,
                request: $request,
            );
        }

        return response()->json([
            'message' => 'Signed out successfully.',
        ]);
    }
}
