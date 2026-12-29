<?php

namespace App\Http\Requests\StaffProfiles;

use App\Enums\EmploymentStatus;
use App\Enums\StaffDepartment;
use App\Support\GuestValidation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreStaffProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user?->can('staff_profiles.manage')) {
            return false;
        }

        if ($this->exists('user_id')) {
            $requestedUserId = $this->input('user_id');
            $isAssigningUser = $requestedUserId !== null && $requestedUserId !== '';

            if ($isAssigningUser && ! ($user->can('users.create') || $user->can('users.update'))) {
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
        return [
            'user_id' => [
                'nullable',
                'integer',
                'exists:users,id',
                Rule::unique('staff_profiles', 'user_id'),
            ],
            'employee_number' => [
                'nullable',
                'string',
                'max:30',
                Rule::unique('staff_profiles', 'employee_number'),
            ],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'department' => ['required', 'string', Rule::enum(StaffDepartment::class)],
            'position' => ['nullable', 'string', 'max:100'],
            'contact_number' => ['nullable', 'string', 'max:30', GuestValidation::philippineMobileRule()],
            'employment_status' => ['sometimes', 'string', Rule::enum(EmploymentStatus::class)],
            'hire_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $userId = $this->input('user_id');
                $department = $this->input('department');

                if (
                    $userId !== null
                    && in_array($department, [StaffDepartment::HOUSEKEEPING->value, StaffDepartment::MAINTENANCE->value], true)
                ) {
                    $validator->errors()->add(
                        'user_id',
                        'Housekeeping and maintenance employees do not hold system login accounts; leave user_id empty.'
                    );
                }
            },
        ];
    }
}
