<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MediaStorageService;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicBrandingController extends Controller
{
    public function __construct(
        private readonly SettingService $settingService,
        private readonly MediaStorageService $mediaStorage,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json([
            'data' => $this->settingService->getPublicBranding(),
        ]);
    }

    public function media(string $category, string $filename): Response|StreamedResponse
    {
        return $this->mediaStorage->streamResponse($category, $filename);
    }
}
