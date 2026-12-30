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
        $trimmed = is_string($reason) ? trim($reason) : '';
        $this->merge([
            'reason' => $trimmed,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'A cancellation reason is required.',
        ];
    }
}
