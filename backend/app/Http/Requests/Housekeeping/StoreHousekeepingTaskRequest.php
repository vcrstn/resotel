<?php

namespace App\Http\Requests\Housekeeping;

use App\Enums\HousekeepingPriority;
use App\Enums\HousekeepingTaskType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreHousekeepingTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('housekeeping.create') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['task_type', 'priority'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = strtolower(trim($this->input($field)));
                $normalized[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($this->has('notes') && is_string($this->input('notes'))) {
            $trimmed = trim($this->input('notes'));
            $normalized['notes'] = $trimmed === '' ? null : $trimmed;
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
            'room_id' => ['required', 'integer', Rule::exists('rooms', 'id')->whereNull('deleted_at')],
            'task_type' => ['required', 'string', Rule::enum(HousekeepingTaskType::class)],
            'priority' => ['sometimes', 'nullable', 'string', Rule::enum(HousekeepingPriority::class)],
            'assigned_staff_id' => ['sometimes', 'nullable', 'integer', Rule::exists('staff_profiles', 'id')->whereNull('deleted_at')],
            'scheduled_for' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
