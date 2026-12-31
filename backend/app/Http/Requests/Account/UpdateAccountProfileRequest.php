<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAccountProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->exists('name') && is_string($this->input('name'))) {
            $normalized['name'] = preg_replace('/\s+/', ' ', trim($this->input('name'))) ?? '';
        }

        if ($this->exists('email') && is_string($this->input('email'))) {
            $normalized['email'] = strtolower(trim($this->input('email')));
        }

        if ($this->exists('contact_number') && is_string($this->input('contact_number'))) {
            $trimmed = trim($this->input('contact_number'));
            $normalized['contact_number'] = $trimmed === '' ? null : $trimmed;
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
        $userId = $this->user()?->getKey();

        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:150',
                Rule::unique('users', 'email')->ignore($userId),
            ],
            'contact_number' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+\-\s()]{7,30}$/'],
            // Explicitly prohibit self-escalation or privileged account mutations.
            'role' => ['prohibited'],
            'role_id' => ['prohibited'],
            'permissions' => ['prohibited'],
            'is_active' => ['prohibited'],
            'password' => ['prohibited'],
            'avatar_path' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Full name is required.',
            'name.min' => 'Full name must be at least 2 characters.',
            'email.required' => 'Email address is required.',
            'email.email' => 'Enter a valid email address.',
            'email.unique' => 'This email address is already in use by another account.',
            'contact_number.regex' => 'Enter a valid contact number using digits, +, spaces, hyphens, or parentheses.',
            'role.prohibited' => 'Account role cannot be modified from profile settings.',
            'role_id.prohibited' => 'Account role cannot be modified from profile settings.',
            'permissions.prohibited' => 'Account permissions cannot be modified from profile settings.',
            'is_active.prohibited' => 'Account status cannot be modified from profile settings.',
            'password.prohibited' => 'Use the Change Password section to update your password.',
            'avatar_path.prohibited' => 'Use the profile photo upload action to change your photo.',
            'email_verified_at.prohibited' => 'Email verification status cannot be set manually.',
        ];
    }
}
