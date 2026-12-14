<?php

namespace App\Http\Requests\Maintenance;

use Illuminate\Foundation\Http\FormRequest;

class VerifyCloseMaintenanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('maintenance.verify_close') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['resolution_notes', 'verification_notes'] as $field) {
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
            'resolution_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'verification_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'mark_room_available_directly' => ['sometimes', 'boolean'],
        ];
    }
}
