<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateHotelProfileRequest;
use App\Http\Requests\Settings\UploadHotelLogoRequest;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

class HotelProfileController extends Controller
{
    public function __construct(
        private readonly SettingService $settingService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $this->settingService->getGroupSettings(SettingService::GROUP_HOTEL_PROFILE);

        return response()->json([
            'data' => $result['data'],
            'meta' => $result['meta'],
            'can_edit' => $this->canEditHotelProfile($user),
        ]);
    }

    public function update(UpdateHotelProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $this->settingService->updateGroup(
            SettingService::GROUP_HOTEL_PROFILE,
            $request->validated(),
            $user,
            $request
        );

        return response()->json([
            'message' => 'Hotel profile updated successfully.',
            'data' => $result['data'],
            'meta' => $result['meta'],
            'can_edit' => true,
        ]);
    }

    public function uploadLogo(UploadHotelLogoRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('logo');

        $result = $this->settingService->updateHotelLogo($file, $user, $request);

        return response()->json([
            'message' => 'Hotel logo uploaded successfully.',
            'data' => $result['data'],
            'meta' => $result['meta'],
            'can_edit' => true,
        ]);
    }

    public function removeLogo(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $this->canEditHotelProfile($user)) {
            return response()->json([
                'message' => 'Only administrators can modify hotel branding.',
            ], Response::HTTP_FORBIDDEN);
        }

        $result = $this->settingService->removeHotelLogo($user, $request);

        return response()->json([
            'message' => 'Hotel logo removed. Default Resotel logo restored.',
            'data' => $result['data'],
            'meta' => $result['meta'],
            'can_edit' => true,
        ]);
    }

    private function canEditHotelProfile(User $user): bool
    {
        return $user->hasRole(UserRole::ADMIN) && $user->hasPermission('settings.update');
    }
}
