<?php

namespace App\Http\Requests\Payments;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

        if ($this->has('reference_number') && is_string($this->input('reference_number'))) {
            $normalized['reference_number'] = PaymentService::normalizeReferenceNumber($this->input('reference_number'));
        }

        if ($this->has('reason') && is_string($this->input('reason'))) {
            $trimmed = trim($this->input('reason'));
            $normalized['reason'] = $trimmed === '' ? null : $trimmed;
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
                $paymentService = app(PaymentService::class);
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
                } elseif (! $validator->errors()->has('reference_number')) {
                    $referenceNumber = PaymentService::normalizeReferenceNumber($this->input('reference_number'));
                    if ($referenceNumber !== null && $paymentService->hasActiveReferenceNumber($referenceNumber)) {
                        $validator->errors()->add(
                            'reference_number',
                            'This payment reference number has already been used by an active payment or refund.'
                        );
                    }
                }

                if (! $validator->errors()->has('paid_at') && $this->filled('paid_at')) {
                    try {
                        $paymentService->resolveValidatedPaidAt(
                            rawPaidAt: $this->input('paid_at'),
                            notBefore: $payment instanceof Payment ? $payment->paid_at : null,
                        );
                    } catch (ValidationException $e) {
                        foreach ($e->errors()['paid_at'] ?? ['The paid_at field is invalid.'] as $message) {
                            $validator->errors()->add('paid_at', $message);
                        }
                    }
                }
            },
        ];
    }
}
