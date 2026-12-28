<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Support\AuthAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PasswordResetController extends Controller
{
    private const GENERIC_FORGOT_MESSAGE = 'If an active account exists for that email address, password reset instructions have been sent.';

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $email = (string) $request->validated('email');
        $user = User::query()->where('email', $email)->first();
        $outcome = 'ignored_unknown';

        if ($user && ! $user->isActive()) {
            $outcome = 'ignored_inactive';
        } elseif ($user && $user->isActive()) {
            try {
                $status = Password::broker()->sendResetLink(['email' => $email]);
                $outcome = $status === Password::RESET_LINK_SENT ? 'reset_link_sent' : 'throttled_or_skipped';
            } catch (Throwable $e) {
                report($e);
                $outcome = 'delivery_failed';
            }
        }

        AuthAuditLogger::record(
            subjectId: $user?->id ?? 0,
            event: 'auth.password_reset_requested',
            description: 'Password reset requested.',
            properties: [
                'email_hash' => AuthAuditLogger::hashIdentifier($email),
                'outcome' => $outcome,
            ],
            causerId: null,
            request: $request,
        );

        return response()->json([
            'message' => self::GENERIC_FORGOT_MESSAGE,
        ]);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $email = (string) $validated['email'];
        $user = User::query()->where('email', $email)->first();

        if (! $user || ! $user->isActive()) {
            AuthAuditLogger::record(
                subjectId: $user?->id ?? 0,
                event: 'auth.password_reset_failed',
                description: 'Password reset failed.',
                properties: [
                    'email_hash' => AuthAuditLogger::hashIdentifier($email),
                    'outcome' => $user ? 'rejected_inactive' : 'invalid_token',
                ],
                causerId: null,
                request: $request,
            );

            return response()->json([
                'message' => 'This password reset link is invalid or has expired.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $revokedTokensCount = 0;

        $status = Password::broker()->reset(
            [
                'email' => $email,
                'password' => $validated['password'],
                'password_confirmation' => $validated['password'],
                'token' => $validated['token'],
            ],
            function (User $resetUser, string $newPassword) use (&$revokedTokensCount): void {
                $resetUser->forceFill([
                    'password' => $newPassword,
                    'remember_token' => Str::random(60),
                ])->save();

                // Revoke all existing Sanctum API tokens after a password reset
                $revokedTokensCount = (int) $resetUser->tokens()->delete();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            AuthAuditLogger::record(
                subjectId: $user->id,
                event: 'auth.password_reset_failed',
                description: 'Password reset failed due to invalid or expired token.',
                properties: [
                    'email_hash' => AuthAuditLogger::hashIdentifier($email),
                    'outcome' => 'invalid_or_expired_token',
                ],
                causerId: null,
                request: $request,
            );

            return response()->json([
                'message' => 'This password reset link is invalid or has expired.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        AuthAuditLogger::record(
            subjectId: $user->id,
            event: 'auth.password_reset_completed',
            description: 'User completed password reset and all existing sessions were revoked.',
            properties: [
                'revoked_tokens_count' => $revokedTokensCount,
                'outcome' => 'succeeded',
            ],
            causerId: $user->id,
            request: $request,
        );

        return response()->json([
            'message' => 'Your password has been reset. Please sign in with your new password.',
        ]);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        if (! Hash::check((string) $validated['current_password'], $user->password)) {
            AuthAuditLogger::record(
                subjectId: $user->id,
                event: 'auth.password_change_failed',
                description: 'Password change rejected due to incorrect current password.',
                properties: [
                    'outcome' => 'invalid_current_password',
                ],
                causerId: $user->id,
                request: $request,
            );

            return response()->json([
                'message' => 'The current password is incorrect.',
                'errors' => [
                    'current_password' => ['The current password is incorrect.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        $revokeAll = (bool) ($validated['revoke_all_tokens'] ?? false);
        $currentTokenId = $user->currentAccessToken()?->getKey();

        if ($revokeAll || $currentTokenId === null) {
            $revokedTokensCount = (int) $user->tokens()->delete();
        } else {
            $revokedTokensCount = (int) $user->tokens()
                ->where('id', '!=', $currentTokenId)
                ->delete();
        }

        AuthAuditLogger::record(
            subjectId: $user->id,
            event: 'auth.password_changed',
            description: 'User changed account password.',
            properties: [
                'revoked_tokens_count' => $revokedTokensCount,
                'revoked_all_tokens' => $revokeAll,
                'outcome' => 'succeeded',
            ],
            causerId: $user->id,
            request: $request,
        );

        return response()->json([
            'message' => 'Password updated successfully.',
            'revoked_sessions_count' => $revokedTokensCount,
        ]);
    }
}
