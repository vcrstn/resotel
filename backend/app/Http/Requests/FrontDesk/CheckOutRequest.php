<?php

namespace App\Http\Requests\FrontDesk;

use Illuminate\Foundation\Http\FormRequest;

class CheckOutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('front_desk.check_out') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('override_reason') && is_string($this->input('override_reason'))) {
            $trimmed = trim($this->input('override_reason'));
            $this->merge([
                'override_reason' => $trimmed === '' ? null : $trimmed,
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'allow_unpaid_override' => ['sometimes', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
