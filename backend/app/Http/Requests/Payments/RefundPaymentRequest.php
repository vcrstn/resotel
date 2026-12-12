<?php

namespace App\Http\Requests\Payments;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RefundPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('payments.refund') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->has('method') && is_string($this->input('method'))) {
            $trimmed = strtolower(trim($this->input('method')));
            $normalized['method'] = $trimmed === '' ? null : $trimmed;
        }

        foreach (['reference_number', 'reason'] as $field) {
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
            'reason' => ['required', 'string', 'max:255'],
            'method' => ['sometimes', 'nullable', 'string', Rule::enum(PaymentMethod::class)],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'paid_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.regex' => 'Refund amount may have at most 2 decimal places.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Payment|null $payment */
                $payment = $this->route('payment');
                $effectiveMethod = $this->input('method') ?? $payment?->method?->value;

                if (
                    in_array($effectiveMethod, [PaymentMethod::CARD->value, PaymentMethod::ONLINE->value], true)
                    && ($this->input('reference_number') === null || trim((string) $this->input('reference_number')) === '')
                ) {
                    $validator->errors()->add(
                        'reference_number',
                        'Reference number is required for Card and Online refunds.'
                    );
                }
            },
        ];
    }
}
