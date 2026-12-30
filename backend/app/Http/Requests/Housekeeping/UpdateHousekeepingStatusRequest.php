<?php

namespace App\Http\Requests\Housekeeping;

use App\Enums\HousekeepingTaskStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateHousekeepingStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('housekeeping.update_status') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->has('status') && is_string($this->input('status'))) {
            $normalized['status'] = strtolower(trim($this->input('status')));
        }

        foreach (['notes', 'reason', 'completion_notes', 'verification_notes'] as $field) {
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
        return [
            'status' => ['required', 'string', Rule::enum(HousekeepingTaskStatus::class)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
            'completion_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'verification_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
