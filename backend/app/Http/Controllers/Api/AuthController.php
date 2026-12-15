<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::query()
            ->where('email', $validated['email'])
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Invalid email or password.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (! $user->isActive()) {
            return response()->json([
                'message' => 'Your account is inactive. Please contact an administrator.',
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
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Signed out successfully.',
        ]);
    }
}
