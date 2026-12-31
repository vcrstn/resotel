<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;

class SettingController extends Controller
{
    public function __construct(
        private readonly SettingService $settingService,
    ) {}

    public function index(): JsonResponse
    {
        $payload = $this->settingService->getAllSettings();

        return response()->json($payload);
    }

    public function update(UpdateSettingsRequest $request, string $group): JsonResponse
    {
        $validated = $request->validated();
        $normalizedGroup = (string) $validated['group'];
        unset($validated['group']);

        $result = $this->settingService->updateGroup(
            group: $normalizedGroup,
            validated: $validated,
            actor: $request->user(),
            request: $request,
        );

        return response()->json([
            'message' => 'Settings updated successfully.',
            'group' => $normalizedGroup,
            'data' => $result['data'],
            'meta' => $result['meta'],
        ]);
    }
}
