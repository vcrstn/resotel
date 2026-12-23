<?php

namespace App\Http\Requests\Inquiries;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class StorePublicInquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $sanitizeLine = static function (mixed $value): mixed {
            if ($value === null) {
                return null;
            }
            if (! is_string($value)) {
                return $value;
            }
            $clean = trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? '');

            return $clean === '' ? null : $clean;
        };

        $sanitizeText = static function (mixed $value): mixed {
            if ($value === null) {
                return null;
            }
            if (! is_string($value)) {
                return $value;
            }
            $clean = trim(strip_tags($value));

            return $clean === '' ? null : $clean;
        };

        $rawGuestsCount = $this->input('guests_count');
        $rawGuestsLabel = $sanitizeLine($this->input('guests_label') ?? $this->input('guests'));

        $parsedGuestsCount = $rawGuestsCount;
        if (($parsedGuestsCount === null || $parsedGuestsCount === '') && is_string($rawGuestsLabel)) {
            if (preg_match('/^\s*(\d+)/', $rawGuestsLabel, $matches) === 1) {
                $parsedGuestsCount = (int) $matches[1];
            }
        } elseif (is_int($parsedGuestsCount) || (is_string($parsedGuestsCount) && preg_match('/^\d+$/', trim($parsedGuestsCount)) === 1)) {
            $parsedGuestsCount = (int) $parsedGuestsCount;
        }

        $email = $this->input('email');
        $normalizedEmail = is_string($email) ? strtolower(trim($email)) : $email;

        $this->merge([
            'full_name' => $sanitizeLine($this->input('full_name')),
            'email' => $normalizedEmail === '' ? null : $normalizedEmail,
            'contact_number' => $sanitizeLine($this->input('contact_number')),
            'preferred_room_type' => $sanitizeLine($this->input('preferred_room_type')),
            'check_in_date' => is_string($this->input('check_in_date'))
                ? trim($this->input('check_in_date'))
                : $this->input('check_in_date'),
            'check_out_date' => is_string($this->input('check_out_date'))
                ? trim($this->input('check_out_date'))
                : $this->input('check_out_date'),
            'guests_count' => $parsedGuestsCount,
            'guests_label' => $rawGuestsLabel,
            'special_requests' => $sanitizeText($this->input('special_requests')),
            'website' => is_string($this->input('website')) ? trim($this->input('website')) : $this->input('website'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $todayManila = CarbonImmutable::now('Asia/Manila')->toDateString();

        return [
            'full_name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:160'],
            'contact_number' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+\-\s().]+$/'],
            'preferred_room_type' => ['required', 'string', 'max:100'],
            'check_in_date' => ['required', 'date_format:Y-m-d', "after_or_equal:{$todayManila}"],
            'check_out_date' => ['required', 'date_format:Y-m-d', 'after:check_in_date'],
            'guests_count' => ['required', 'integer', 'min:1', 'max:20'],
            'guests_label' => ['nullable', 'string', 'max:30'],
            'special_requests' => ['nullable', 'string', 'max:1000'],
            // Honeypot spam trap: must remain empty for legitimate submissions
            'website' => ['nullable', 'string', 'max:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'full_name.required' => 'Please enter your full name.',
            'full_name.min' => 'Full name must be at least 2 characters.',
            'email.required' => 'Please enter your email address.',
            'email.email' => 'Please enter a valid email address.',
            'contact_number.regex' => 'Please enter a valid contact number.',
            'preferred_room_type.required' => 'Please select a preferred room type.',
            'check_in_date.required' => 'Please select a check-in date.',
            'check_in_date.date_format' => 'Check-in date must use YYYY-MM-DD format.',
            'check_in_date.after_or_equal' => 'Check-in date cannot be in the past.',
            'check_out_date.required' => 'Please select a check-out date.',
            'check_out_date.date_format' => 'Check-out date must use YYYY-MM-DD format.',
            'check_out_date.after' => 'Check-out date must be after check-in date.',
            'guests_count.required' => 'Please select the number of guests.',
            'guests_count.integer' => 'Please provide a valid number of guests.',
            'guests_count.min' => 'At least 1 guest is required.',
            'guests_count.max' => 'Maximum of 20 guests per inquiry.',
            'website.max' => 'Unable to process submission.',
        ];
    }
}
