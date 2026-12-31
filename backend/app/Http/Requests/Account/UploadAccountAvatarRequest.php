<?php

namespace App\Http\Requests\Account;

use App\Services\MediaStorageService;
use Illuminate\Foundation\Http\FormRequest;

class UploadAccountAvatarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'avatar' => [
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
            'avatar.required' => 'Please select a profile photo to upload.',
            'avatar.file' => 'The profile photo must be a valid uploaded file.',
            'avatar.max' => 'Profile photo must not exceed 2 MB.',
            'avatar.mimes' => 'Profile photo must be a PNG, JPG, or WebP image.',
            'avatar.mimetypes' => 'Profile photo must be a PNG, JPG, or WebP image.',
        ];
    }
}
