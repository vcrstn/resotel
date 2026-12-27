<?php

namespace App\Http\Requests\Users;

use App\Enums\StaffDepartment;
use App\Enums\UserRole;
use App\Models\StaffProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('users.create') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->has('name') && is_string($this->input('name'))) {
            $trimmed = trim($this->input('name'));
            $normalized['name'] = $trimmed === '' ? null : $trimmed;
        }

        if ($this->has('email') && is_string($this->input('email'))) {
            $trimmed = strtolower(trim($this->input('email')));
            $normalized['email'] = $trimmed === '' ? null : $trimmed;
        }

        if ($this->has('role') && is_string($this->input('role'))) {
            $trimmed = strtolower(trim($this->input('role')));
            $normalized['role'] = $trimmed === '' ? null : $trimmed;
        }

        if ($this->has('staff_profile_id') && $this->input('staff_profile_id') === '') {
            $normalized['staff_profile_id'] = null;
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
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:160',
                Rule::unique('users', 'email'),
            ],
            'password' => [
                'required',
                'string',
                'confirmed',
                Password::min(8)->mixedCase()->numbers(),
            ],
            'role' => [
                'required',
                'string',
                Rule::in([UserRole::MANAGER->value, UserRole::FRONT_DESK->value]),
            ],
            'is_active' => ['sometimes', 'boolean'],
            'staff_profile_id' => [
                'nullable',
                'integer',
                Rule::exists('staff_profiles', 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.in' => 'Role must be either manager or front_desk. Admin accounts cannot be created through staff account provisioning.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('staff_profile_id')) {
                    return;
                }

                $staffProfileId = $this->input('staff_profile_id');
                if ($staffProfileId === null) {
                    return;
                }

                $profile = StaffProfile::query()->find((int) $staffProfileId);
                if (! $profile) {
                    return;
                }

                if ($profile->user_id !== null) {
                    $validator->errors()->add(
                        'staff_profile_id',
                        'This staff profile is already linked to a system login account.'
                    );

                    return;
                }

                if (in_array($profile->department?->value, [
                    StaffDepartment::HOUSEKEEPING->value,
                    StaffDepartment::MAINTENANCE->value,
                ], true)) {
                    $validator->errors()->add(
                        'staff_profile_id',
                        'Housekeeping and maintenance staff profiles cannot be linked to system login accounts.'
                    );
                }
            },
        ];
    }
}
