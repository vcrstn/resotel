<?php

namespace App\Http\Requests\Maintenance;

use App\Enums\MaintenanceCategory;
use App\Enums\MaintenanceLocationType;
use App\Enums\MaintenancePriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMaintenanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('maintenance.create') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['location_type', 'category', 'priority'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = strtolower(trim($this->input($field)));
                $normalized[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        foreach (['common_location', 'description', 'notes'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $normalized[$field] = $trimmed === '' ? null : $trimmed;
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
        $locationType = $this->input('location_type');

        return [
            'location_type' => ['required', 'string', Rule::enum(MaintenanceLocationType::class)],
            'room_id' => [
                Rule::requiredIf($locationType === MaintenanceLocationType::GUEST_ROOM->value),
                Rule::prohibitedIf($locationType === MaintenanceLocationType::COMMON_AREA->value),
                'nullable',
                'integer',
                Rule::exists('rooms', 'id')->whereNull('deleted_at'),
            ],
            'common_location' => [
                Rule::requiredIf($locationType === MaintenanceLocationType::COMMON_AREA->value),
                Rule::prohibitedIf($locationType === MaintenanceLocationType::GUEST_ROOM->value),
                'nullable',
                'string',
                'max:150',
            ],
            'category' => ['required', 'string', Rule::enum(MaintenanceCategory::class)],
            'description' => ['required', 'string', 'max:2000'],
            'priority' => ['sometimes', 'nullable', 'string', Rule::enum(MaintenancePriority::class)],
            'room_out_of_service' => ['sometimes', 'boolean'],
            'assigned_staff_id' => ['sometimes', 'nullable', 'integer', Rule::exists('staff_profiles', 'id')->whereNull('deleted_at')],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
