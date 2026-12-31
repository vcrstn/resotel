<?php

namespace App\Http\Requests\Settings;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class UpdateHotelProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->hasRole(UserRole::ADMIN)
            && $user->hasPermission('settings.update');
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['hotel_name', 'address', 'contact_number', 'email', 'website'] as $field) {
            if (! $this->exists($field)) {
                continue;
            }

            $value = $this->input($field);
            if (is_string($value)) {
                $trimmed = trim($value);
                $normalized[$field] = $field === 'email'
                    ? ($trimmed === '' ? '' : strtolower($trimmed))
                    : ($trimmed === '' ? null : $trimmed);
            }
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'hotel_name' => ['required', 'string', 'min:2', 'max:120'],
            'address' => ['required', 'string', 'min:3', 'max:500'],
            'contact_number' => ['required', 'string', 'max:40', 'regex:/^[0-9+\-\s()]{7,30}$/'],
            'email' => ['required', 'string', 'email:rfc', 'max:150'],
            'website' => ['nullable', 'string', 'url:http,https', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'hotel_name.required' => 'Hotel name is required.',
            'address.required' => 'Hotel address is required.',
            'contact_number.required' => 'Contact number is required.',
            'contact_number.regex' => 'Enter a valid contact number using digits, +, spaces, hyphens, or parentheses.',
            'email.required' => 'Hotel email address is required.',
            'email.email' => 'Enter a valid hotel email address.',
            'website.url' => 'Website must be a valid http:// or https:// URL.',
        ];
    }
}
