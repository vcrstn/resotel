<?php

namespace App\Http\Requests\Reservations;

use Illuminate\Foundation\Http\FormRequest;

class CancelReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reservations.cancel') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $reason = $this->input('cancellation_reason', $this->input('reason'));
        if (is_string($reason)) {
            $trimmed = trim($reason);
            $this->merge([
                'cancellation_reason' => $trimmed === '' ? null : $trimmed,
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'cancellation_reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
