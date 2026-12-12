<?php

namespace App\Http\Requests\Reservations;

use Illuminate\Foundation\Http\FormRequest;

class AvailabilitySearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reservations.view') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'check_in_date' => ['required', 'date_format:Y-m-d'],
            'check_out_date' => ['required', 'date_format:Y-m-d', 'after:check_in_date'],
            'room_type_id' => ['nullable', 'integer', 'exists:room_types,id'],
            'min_occupancy' => ['nullable', 'integer', 'min:1', 'max:255'],
            'floor' => ['nullable', 'integer', 'min:-5', 'max:200'],
            'exclude_reservation_id' => ['nullable', 'integer', 'exists:reservations,id'],
        ];
    }
}
