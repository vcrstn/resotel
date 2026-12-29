<?php

namespace App\Http\Requests\StaffProfiles;

use App\Enums\EmploymentStatus;
use App\Enums\StaffDepartment;
use App\Models\StaffProfile;
use App\Support\GuestValidation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateStaffProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user?->can('staff_profiles.manage')) {
            return false;
        }

        if ($this->exists('user_id')) {
            /** @var StaffProfile $staffProfile */
            $staffProfile = $this->route('staffProfile');

            $normalizeUserId = static fn (mixed $value): ?string => ($value === null || $value === '')
                ? null
                : (is_scalar($value) ? trim((string) $value) : '__non_scalar__');

            $isChangingUserLink = $normalizeUserId($this->input('user_id')) !== $normalizeUserId($staffProfile->user_id);

            if ($isChangingUserLink && ! ($user->can('users.create') || $user->can('users.update'))) {
                return false;
            }
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['employee_number', 'first_name', 'middle_name', 'last_name', 'position', 'notes'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $normalized[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($this->has('contact_number') && is_string($this->input('contact_number'))) {
            $normalized['contact_number'] = GuestValidation::normalizePhilippineMobile($this->input('contact_number'));
        }

        foreach (['department', 'employment_status'] as $enumField) {
            if ($this->has($enumField) && is_string($this->input($enumField))) {
                $normalized[$enumField] = strtolower(trim($this->input($enumField)));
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
        /** @var StaffProfile $staffProfile */
        $staffProfile = $this->route('staffProfile');

        return [
            'user_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:users,id',
                Rule::unique('staff_profiles', 'user_id')->ignore($staffProfile->id),
            ],
            'employee_number' => [
                'sometimes',
                'required',
                'string',
                'max:30',
                Rule::unique('staff_profiles', 'employee_number')->ignore($staffProfile->id),
            ],
            'first_name' => ['sometimes', 'required', 'string', 'max:100'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'last_name' => ['sometimes', 'required', 'string', 'max:100'],
            'department' => ['sometimes', 'required', 'string', Rule::enum(StaffDepartment::class)],
            'position' => ['sometimes', 'nullable', 'string', 'max:100'],
            'contact_number' => ['sometimes', 'nullable', 'string', 'max:30', GuestValidation::philippineMobileRule()],
            'employment_status' => ['sometimes', 'required', 'string', Rule::enum(EmploymentStatus::class)],
            'hire_date' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var StaffProfile $staffProfile */
                $staffProfile = $this->route('staffProfile');

                $effectiveUserId = $this->exists('user_id')
                    ? $this->input('user_id')
                    : $staffProfile->user_id;

                $effectiveDepartment = $this->exists('department')
                    ? $this->input('department')
                    : $staffProfile->department?->value;

                if (
                    $effectiveUserId !== null
                    && in_array($effectiveDepartment, [StaffDepartment::HOUSEKEEPING->value, StaffDepartment::MAINTENANCE->value], true)
                ) {
                    $validator->errors()->add(
                        'user_id',
                        'Housekeeping and maintenance employees do not hold system login accounts; detach user_id first.'
                    );
                }
            },
        ];
    }
}
