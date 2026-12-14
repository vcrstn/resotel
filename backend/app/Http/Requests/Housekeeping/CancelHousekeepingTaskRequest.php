<?php

namespace App\Http\Requests\Housekeeping;

use Illuminate\Foundation\Http\FormRequest;

class CancelHousekeepingTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('housekeeping.cancel') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $reason = $this->input('reason', $this->input('notes'));
        if (is_string($reason)) {
            $trimmed = trim($reason);
            $this->merge([
                'reason' => $trimmed === '' ? null : $trimmed,
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
