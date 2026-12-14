<?php

namespace App\Http\Requests\Housekeeping;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmRoomReadinessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('housekeeping.confirm_readiness') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['verification_notes', 'completion_notes'] as $field) {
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
            'verification_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'completion_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
