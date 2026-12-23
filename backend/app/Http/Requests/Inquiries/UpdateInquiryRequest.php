<?php

namespace App\Http\Requests\Inquiries;

use App\Enums\InquiryStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inquiries.update') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('status') && is_string($this->input('status'))) {
            $this->merge([
                'status' => strtolower(trim($this->input('status'))),
            ]);
        }

        if ($this->has('internal_notes')) {
            $raw = $this->input('internal_notes');
            if ($raw === null) {
                $this->merge(['internal_notes' => null]);
            } elseif (is_string($raw)) {
                $trimmed = trim($raw);
                $this->merge([
                    'internal_notes' => $trimmed === '' ? null : $trimmed,
                ]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'required', 'string', Rule::in(InquiryStatus::values())],
            'internal_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'id' => ['prohibited'],
            'reference' => ['prohibited'],
            'full_name' => ['prohibited'],
            'email' => ['prohibited'],
            'contact_number' => ['prohibited'],
            'preferred_room_type' => ['prohibited'],
            'check_in_date' => ['prohibited'],
            'check_out_date' => ['prohibited'],
            'guests_count' => ['prohibited'],
            'guests_label' => ['prohibited'],
            'special_requests' => ['prohibited'],
            'handled_by' => ['prohibited'],
            'handled_at' => ['prohibited'],
            'source' => ['prohibited'],
            'ip_address' => ['prohibited'],
        ];
    }
}
