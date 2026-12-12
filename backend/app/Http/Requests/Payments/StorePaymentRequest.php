<?php

namespace App\Http\Requests\Payments;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('payments.record') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->has('method') && is_string($this->input('method'))) {
            $normalized['method'] = strtolower(trim($this->input('method')));
        }

        foreach (['reference_number', 'notes'] as $field) {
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
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'method' => ['required', 'string', Rule::enum(PaymentMethod::class)],
            'reference_number' => [
                'nullable',
                'string',
                'max:100',
                Rule::requiredIf(fn (): bool => in_array(
                    $this->input('method'),
                    [PaymentMethod::CARD->value, PaymentMethod::ONLINE->value],
                    true
                )),
            ],
            'guest_id' => [
                'nullable',
                'integer',
                Rule::exists('guests', 'id')->whereNull('deleted_at'),
            ],
            'paid_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'payment_status' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.regex' => 'Payment amount may have at most 2 decimal places.',
            'reference_number.required' => 'Reference number is required for Card and Online payments.',
            'payment_status.prohibited' => 'Reservation payment status is automatically derived from recorded payments and cannot be set manually.',
        ];
    }
}
