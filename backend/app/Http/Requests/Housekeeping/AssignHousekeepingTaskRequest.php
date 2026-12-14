<?php

namespace App\Http\Requests\Housekeeping;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignHousekeepingTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('housekeeping.assign') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('assigned_staff_id') && $this->has('staff_profile_id')) {
            $this->merge([
                'assigned_staff_id' => $this->input('staff_profile_id'),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'assigned_staff_id' => ['required', 'integer', Rule::exists('staff_profiles', 'id')->whereNull('deleted_at')],
        ];
    }
}
