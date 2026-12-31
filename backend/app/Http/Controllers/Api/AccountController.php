<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdateAccountProfileRequest;
use App\Http\Requests\Account\UploadAccountAvatarRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\MediaStorageService;
use App\Support\AuthAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class AccountController extends Controller
{
    public function __construct(
        private readonly MediaStorageService $mediaStorage,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'user' => new UserResource($user),
        ]);
    }

    public function update(UpdateAccountProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $before = [
            'name' => $user->name,
            'email' => $user->email,
            'contact_number' => $user->contact_number,
        ];

        $emailChanged = strtolower((string) $user->email) !== strtolower((string) $validated['email']);
        $changedKeys = [];

        DB::transaction(function () use ($user, $validated, $before, $emailChanged, &$changedKeys): void {
            $user->name = $validated['name'];
            $user->email = $validated['email'];
            $user->contact_number = $validated['contact_number'] ?? null;

            if ($emailChanged) {
                // Never preserve an older verification timestamp when email changes.
                $user->email_verified_at = null;
            }

            $user->save();

            foreach (['name', 'email', 'contact_number'] as $key) {
                if ($before[$key] !== $user->{$key}) {
                    $changedKeys[] = $key;
                }
            }
        });

        // Log outside transaction via AuthAuditLogger so non-essential logging failures never
        // roll back a successful profile update.
        $nonEmailChangedKeys = array_values(array_filter(
            $changedKeys,
            static fn (string $k): bool => $k !== 'email'
        ));

        if ($nonEmailChangedKeys !== []) {
            AuthAuditLogger::record(
                subjectId: $user->id,
                event: 'account.profile_updated',
                description: 'User updated their account profile.',
                properties: [
                    'changed_fields' => $nonEmailChangedKeys,
                    'email_changed' => $emailChanged,
                ],
                causerId: $user->id,
                request: $request,
            );
        }

        if ($emailChanged) {
            AuthAuditLogger::record(
                subjectId: $user->id,
                event: 'account.email_changed',
                description: 'User changed their account email address.',
                properties: [
                    'changed_fields' => ['email'],
                ],
                causerId: $user->id,
                request: $request,
            );
        }

        $user->refresh();

        return response()->json([
            'message' => 'Profile updated successfully.',
            'user' => new UserResource($user),
        ]);
    }

    public function uploadAvatar(UploadAccountAvatarRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('avatar');
        $previousPath = is_string($user->avatar_path) && trim($user->avatar_path) !== ''
            ? trim($user->avatar_path)
            : null;
        $fileMetadata = AuthAuditLogger::safeFileMetadata($file);

        $this->mediaStorage->storeAndReplace(
            file: $file,
            category: MediaStorageService::CATEGORY_AVATARS,
            prefix: 'user-'.$user->id,
            previousPath: $previousPath,
            persistPath: function (string $storagePath) use ($user): void {
                $user->forceFill(['avatar_path' => $storagePath])->save();
            },
            field: 'avatar',
        );

        $replaced = $previousPath !== null;
        AuthAuditLogger::record(
            subjectId: $user->id,
            event: $replaced ? 'account.avatar_replaced' : 'account.avatar_uploaded',
            description: $replaced
                ? 'User replaced their profile photo.'
                : 'User uploaded a profile photo.',
            properties: array_merge([
                'replaced_existing' => $replaced,
            ], $fileMetadata),
            causerId: $user->id,
            request: $request,
        );

        $user->refresh();

        return response()->json([
            'message' => 'Profile photo updated successfully.',
            'user' => new UserResource($user),
        ]);
    }

    public function removeAvatar(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $previousPath = is_string($user->avatar_path) && trim($user->avatar_path) !== ''
            ? trim($user->avatar_path)
            : null;

        $this->mediaStorage->removeAndClear($previousPath, function () use ($user): void {
            $user->forceFill(['avatar_path' => null])->save();
        });

        AuthAuditLogger::record(
            subjectId: $user->id,
            event: 'account.avatar_removed',
            description: 'User removed their profile photo.',
            properties: [
                'had_avatar' => $previousPath !== null,
            ],
            causerId: $user->id,
            request: $request,
        );

        $user->refresh();

        return response()->json([
            'message' => 'Profile photo removed.',
            'user' => new UserResource($user),
        ]);
    }
}
