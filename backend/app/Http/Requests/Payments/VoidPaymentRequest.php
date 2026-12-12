<?php

namespace App\Http\Requests\Payments;

use Illuminate\Foundation\Http\FormRequest;

class VoidPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('payments.void') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $reason = $this->input('void_reason', $this->input('reason'));
        if (is_string($reason)) {
            $trimmed = trim($reason);
            $this->merge([
                'void_reason' => $trimmed === '' ? null : $trimmed,
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'void_reason' => ['required', 'string', 'max:255'],
        ];
    }
}
