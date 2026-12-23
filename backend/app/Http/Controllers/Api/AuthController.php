<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::query()
            ->where('email', $validated['email'])
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            $this->recordAuthAuditLog(
                subjectId: 0,
                event: 'auth.login_failed',
                description: 'Failed login attempt.',
                properties: [
                    'email_hash' => hash('sha256', $validated['email']),
                    'ip_address' => $request->ip(),
                    'user_agent' => $this->truncateUserAgent($request->userAgent()),
                ],
                causerId: null,
            );

            return response()->json([
                'message' => 'Invalid email or password.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (! $user->isActive()) {
            $this->recordAuthAuditLog(
                subjectId: $user->id,
                event: 'auth.login_rejected_inactive',
                description: 'Login rejected for inactive user account.',
                properties: [
                    'ip_address' => $request->ip(),
                    'user_agent' => $this->truncateUserAgent($request->userAgent()),
                ],
                causerId: $user->id,
            );

            return response()->json([
                'message' => 'Your account is inactive. Please contact an administrator.',
                'code' => 'account_inactive',
            ], Response::HTTP_FORBIDDEN);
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

        $this->recordAuthAuditLog(
            subjectId: $user->id,
            event: 'auth.login_succeeded',
            description: 'User authenticated successfully.',
            properties: [
                'ip_address' => $request->ip(),
                'device_name' => $deviceName,
                'remember_me' => $rememberMe,
                'token_id' => $token->accessToken->getKey(),
                'token_expires_at' => $expiresAt->toIso8601String(),
            ],
            causerId: $user->id,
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
            $this->recordAuthAuditLog(
                subjectId: $user->id,
                event: 'auth.logout',
                description: 'User signed out and revoked access token.',
                properties: [
                    'token_id' => $tokenId,
                    'ip_address' => $request->ip(),
                ],
                causerId: $user->id,
            );
        }

        return response()->json([
            'message' => 'Signed out successfully.',
        ]);
    }

    /**
     * Persist an authentication security audit record without ever disrupting auth enforcement.
     *
     * @param  array<string, mixed>  $properties
     */
    private function recordAuthAuditLog(
        int $subjectId,
        string $event,
        string $description,
        array $properties,
        ?int $causerId,
    ): void {
        try {
            ActivityLog::query()->create([
                'subject_type' => User::class,
                'subject_id' => $subjectId,
                'event' => $event,
                'description' => $description,
                'properties' => $properties,
                'causer_id' => $causerId,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function truncateUserAgent(?string $userAgent): ?string
    {
        if ($userAgent === null) {
            return null;
        }

        $trimmed = trim($userAgent);

        return $trimmed === '' ? null : mb_substr($trimmed, 0, 255);
    }
}
