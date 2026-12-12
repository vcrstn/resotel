<?php

namespace App\Http\Requests\Reservations;

use App\Enums\PaymentMethod;
use App\Enums\ReservationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reservations.create') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['status', 'preferred_payment_method'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = strtolower(trim($this->input($field)));
                $normalized[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($this->has('special_requests') && is_string($this->input('special_requests'))) {
            $trimmed = trim($this->input('special_requests'));
            $normalized['special_requests'] = $trimmed === '' ? null : $trimmed;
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
            'primary_guest_id' => [
                'required',
                'integer',
                Rule::exists('guests', 'id')->whereNull('deleted_at'),
            ],
            'guest_ids' => ['sometimes', 'array'],
            'guest_ids.*' => [
                'integer',
                Rule::exists('guests', 'id')->whereNull('deleted_at'),
            ],
            'check_in_date' => ['required', 'date_format:Y-m-d'],
            'check_out_date' => ['required', 'date_format:Y-m-d', 'after:check_in_date'],
            'guests_count' => ['required', 'integer', 'min:1', 'max:255'],
            'status' => [
                'sometimes',
                'string',
                Rule::in([
                    ReservationStatus::PENDING->value,
                    ReservationStatus::CONFIRMED->value,
                ]),
            ],
            'preferred_payment_method' => ['nullable', 'string', Rule::enum(PaymentMethod::class)],
            'payment_status' => ['prohibited'],
            'special_requests' => ['nullable', 'string', 'max:2000'],
            'rooms' => ['required', 'array', 'min:1'],
            'rooms.*.room_type_id' => [
                'required',
                'integer',
                Rule::exists('room_types', 'id')->whereNull('deleted_at'),
            ],
            'rooms.*.room_id' => [
                'nullable',
                'integer',
                Rule::exists('rooms', 'id')->whereNull('deleted_at'),
            ],
            'rooms.*.quantity' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'rooms.*.rate_per_night' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rooms.*.rate_per_night.prohibited' => 'Room nightly rates are derived from the assigned room type base price and cannot be overridden.',
            'payment_status.prohibited' => 'Reservation payment status is automatically derived from recorded payments and cannot be set manually.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $rooms = $this->input('rooms', []);
                if (! is_array($rooms)) {
                    return;
                }

                foreach ($rooms as $index => $line) {
                    if (
                        is_array($line)
                        && ! empty($line['room_id'])
                        && isset($line['quantity'])
                        && (int) $line['quantity'] > 1
                    ) {
                        $validator->errors()->add(
                            "rooms.{$index}.quantity",
                            'Quantity must be 1 when assigning a specific physical room.'
                        );
                    }
                }
            },
        ];
    }
}
