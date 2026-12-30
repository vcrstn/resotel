<?php

namespace App\Http\Requests\Payments;

use App\Enums\PaymentMethod;
use App\Models\Reservation;
use App\Services\PaymentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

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

        if ($this->has('reference_number') && is_string($this->input('reference_number'))) {
            $normalized['reference_number'] = PaymentService::normalizeReferenceNumber($this->input('reference_number'));
        }

        if ($this->has('notes') && is_string($this->input('notes'))) {
            $trimmed = trim($this->input('notes'));
            $normalized['notes'] = $trimmed === '' ? null : $trimmed;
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
            'card_number' => ['prohibited'],
            'cvv' => ['prohibited'],
            'expiry_date' => ['prohibited'],
            'sender_account_number' => ['prohibited'],
            'account_number' => ['prohibited'],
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
            'card_number.prohibited' => 'Card numbers must never be submitted to or stored by the server.',
            'cvv.prohibited' => 'Card security codes (CVV) must never be submitted to or stored by the server.',
            'expiry_date.prohibited' => 'Card expiry dates must never be submitted to or stored by the server.',
            'sender_account_number.prohibited' => 'Raw sender account numbers must never be submitted to or stored by the server.',
            'account_number.prohibited' => 'Raw account numbers must never be submitted to or stored by the server.',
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

                if (! $validator->errors()->has('reference_number')) {
                    $referenceNumber = PaymentService::normalizeReferenceNumber($this->input('reference_number'));
                    if ($referenceNumber !== null && $paymentService->hasActiveReferenceNumber($referenceNumber)) {
                        $validator->errors()->add(
                            'reference_number',
                            'This payment reference number has already been used by an active payment or refund.'
                        );
                    }
                }

                if (! $validator->errors()->has('guest_id') && $this->filled('guest_id')) {
                    /** @var Reservation|null $reservation */
                    $reservation = $this->route('reservation');
                    if (
                        $reservation instanceof Reservation
                        && ! $paymentService->isGuestAssociatedWithReservation($reservation, (int) $this->input('guest_id'))
                    ) {
                        $validator->errors()->add(
                            'guest_id',
                            'The selected guest is not associated with this reservation.'
                        );
                    }
                }

                if (! $validator->errors()->has('paid_at') && $this->filled('paid_at')) {
                    try {
                        $paymentService->resolveValidatedPaidAt($this->input('paid_at'));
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
