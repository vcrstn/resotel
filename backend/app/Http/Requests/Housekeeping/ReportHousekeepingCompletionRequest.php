<?php

namespace App\Http\Requests\Housekeeping;

use Illuminate\Foundation\Http\FormRequest;

class ReportHousekeepingCompletionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('housekeeping.update_status') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('completion_notes') && is_string($this->input('completion_notes'))) {
            $trimmed = trim($this->input('completion_notes'));
            $this->merge([
                'completion_notes' => $trimmed === '' ? null : $trimmed,
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'completion_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
