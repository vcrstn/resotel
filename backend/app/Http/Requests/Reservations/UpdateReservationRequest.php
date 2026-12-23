<?php

namespace App\Http\Requests\Reservations;

use App\Enums\PaymentMethod;
use App\Enums\ReservationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reservations.update') ?? false;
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
                'sometimes',
                'required',
                'integer',
                Rule::exists('guests', 'id')->whereNull('deleted_at'),
            ],
            'guest_ids' => ['sometimes', 'array'],
            'guest_ids.*' => [
                'integer',
                Rule::exists('guests', 'id')->whereNull('deleted_at'),
            ],
            'check_in_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'check_out_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'guests_count' => ['sometimes', 'required', 'integer', 'min:1', 'max:255'],
            'status' => [
                'sometimes',
                'required',
                'string',
                Rule::in([
                    ReservationStatus::PENDING->value,
                    ReservationStatus::CONFIRMED->value,
                ]),
            ],
            'preferred_payment_method' => ['sometimes', 'nullable', 'string', Rule::enum(PaymentMethod::class)],
            'payment_status' => ['prohibited'],
            'special_requests' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'rooms' => ['sometimes', 'required', 'array', 'min:1'],
            'rooms.*.id' => ['sometimes', 'nullable', 'integer'],
            'rooms.*.room_type_id' => [
                'required_with:rooms',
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

                $seenExistingIds = [];

                foreach ($rooms as $index => $line) {
                    if (! is_array($line)) {
                        continue;
                    }

                    $hasExistingId = array_key_exists('id', $line)
                        && $line['id'] !== null
                        && $line['id'] !== '';

                    if ($hasExistingId) {
                        if (is_numeric($line['id'])) {
                            $existingId = (int) $line['id'];
                            if (isset($seenExistingIds[$existingId])) {
                                $validator->errors()->add(
                                    "rooms.{$index}.id",
                                    'Each existing reservation room ID may only appear once in the rooms list.'
                                );
                            } else {
                                $seenExistingIds[$existingId] = true;
                            }
                        }

                        if (isset($line['quantity']) && (int) $line['quantity'] > 1) {
                            $validator->errors()->add(
                                "rooms.{$index}.quantity",
                                'Quantity must be 1 when referencing an existing reservation room.'
                            );
                        }
                    }

                    if (
                        ! empty($line['room_id'])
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
