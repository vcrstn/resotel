<?php

namespace App\Http\Controllers\Api;

use App\Enums\StaffDepartment;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Resources\UserResource;
use App\Models\ActivityLog;
use App\Models\StaffProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class UserController extends Controller
{
    public function store(StoreUserRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $staffProfileId = isset($validated['staff_profile_id']) ? (int) $validated['staff_profile_id'] : null;

        /** @var array{user: User, profile: StaffProfile|null} $result */
        $result = DB::transaction(function () use ($validated, $staffProfileId, $request): array {
            $lockedProfile = null;

            if ($staffProfileId !== null) {
                $lockedProfile = StaffProfile::query()
                    ->whereKey($staffProfileId)
                    ->lockForUpdate()
                    ->first();

                if (! $lockedProfile) {
                    throw ValidationException::withMessages([
                        'staff_profile_id' => ['The selected staff profile is no longer available.'],
                    ]);
                }

                if ($lockedProfile->user_id !== null) {
                    throw ValidationException::withMessages([
                        'staff_profile_id' => ['This staff profile is already linked to a system login account.'],
                    ]);
                }

                if (in_array($lockedProfile->department?->value, [
                    StaffDepartment::HOUSEKEEPING->value,
                    StaffDepartment::MAINTENANCE->value,
                ], true)) {
                    throw ValidationException::withMessages([
                        'staff_profile_id' => ['Housekeeping and maintenance staff profiles cannot be linked to system login accounts.'],
                    ]);
                }
            }

            $user = new User;
            $user->fill([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => UserRole::from($validated['role']),
                'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
            ]);
            $user->email_verified_at = now();
            $user->save();

            if ($lockedProfile !== null) {
                $lockedProfile->user_id = $user->id;
                $lockedProfile->save();
            }

            ActivityLog::query()->create([
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'event' => 'created',
                'description' => "System login account created for {$user->name} ({$user->role->value}).",
                'properties' => [
                    'role' => $user->role->value,
                    'is_active' => $user->isActive(),
                    'staff_profile_id' => $lockedProfile?->id,
                ],
                'causer_id' => $request->user()?->id,
            ]);

            return [
                'user' => $user,
                'profile' => $lockedProfile,
            ];
        });

        $user = $result['user'];
        $linkedProfile = $result['profile'];
        $user->load('roleDefinition.permissions');

        return response()->json([
            'message' => 'Login account created successfully.',
            'data' => new UserResource($user),
            'staff_profile_id' => $linkedProfile?->id,
        ], Response::HTTP_CREATED);
    }
}
