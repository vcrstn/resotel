<?php

namespace App\Http\Requests\Settings;

use App\Enums\UserRole;
use App\Services\MediaStorageService;
use Illuminate\Foundation\Http\FormRequest;

class UploadHotelLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->hasRole(UserRole::ADMIN)
            && $user->hasPermission('settings.update');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'logo' => [
                'required',
                'file',
                'max:'.MediaStorageService::MAX_IMAGE_KB,
                'mimes:png,jpg,jpeg,webp',
                'mimetypes:image/png,image/jpeg,image/webp',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'logo.required' => 'Please select a logo image to upload.',
            'logo.file' => 'The logo must be a valid uploaded file.',
            'logo.max' => 'Hotel logo must not exceed 2 MB.',
            'logo.mimes' => 'Hotel logo must be a PNG, JPG, or WebP image.',
            'logo.mimetypes' => 'Hotel logo must be a PNG, JPG, or WebP image.',
        ];
    }
}
