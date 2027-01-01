<?php

namespace App\Http\Requests\Settings;

use App\Enums\PaymentMethod;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Services\SettingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user || ! $user->can('settings.update')) {
            return false;
        }

        $group = strtolower(trim((string) $this->route('group')));
        if ($group === SettingService::GROUP_HOTEL_PROFILE) {
            return $user->hasRole(UserRole::ADMIN);
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $group = strtolower(trim((string) $this->route('group')));
        $normalized = ['group' => $group];

        foreach (['hotel_name', 'logo_url', 'address', 'contact_number', 'email', 'website', 'date_format', 'timezone', 'language', 'default_check_in_time', 'default_check_out_time'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $normalized[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($this->has('currency') && is_string($this->input('currency'))) {
            $trimmed = strtoupper(trim($this->input('currency')));
            $normalized['currency'] = $trimmed === '' ? null : $trimmed;
        }

        foreach (['default_status', 'default_payment_method'] as $enumField) {
            if ($this->has($enumField) && is_string($this->input($enumField))) {
                $trimmed = strtolower(trim($this->input($enumField)));
                $normalized[$enumField] = $trimmed === '' ? null : $trimmed;
            }
        }

        $this->merge($normalized);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $group = (string) $this->input('group');

        $rules = [
            'group' => ['required', 'string', Rule::in(SettingService::GROUPS)],
        ];

        return match ($group) {
            SettingService::GROUP_HOTEL_PROFILE => array_merge($rules, [
                'hotel_name' => ['required', 'string', 'max:150'],
                'logo_url' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:500',
                    'url:https',
                    'starts_with:https://',
                ],
                'address' => ['required', 'string', 'max:500'],
                'contact_number' => ['required', 'string', 'max:50'],
                'email' => ['required', 'email', 'max:150'],
                'website' => ['sometimes', 'nullable', 'string', 'max:255', 'url:http,https'],
            ]),

            SettingService::GROUP_GENERAL => array_merge($rules, [
                'currency' => ['required', 'string', Rule::in(['PHP', 'USD', 'EUR'])],
                'date_format' => ['required', 'string', Rule::in(['MMM D, YYYY', 'MM/DD/YYYY', 'DD/MM/YYYY', 'YYYY-MM-DD'])],
                'timezone' => ['required', 'string', Rule::in(['Asia/Manila', 'Asia/Singapore', 'Asia/Tokyo', 'UTC'])],
                'language' => ['required', 'string', Rule::in(['English', 'Filipino'])],
            ]),

            SettingService::GROUP_RESERVATION => array_merge($rules, [
                'default_check_in_time' => ['required', 'date_format:H:i'],
                'default_check_out_time' => ['required', 'date_format:H:i'],
                'default_status' => [
                    'required',
                    'string',
                    Rule::in([
                        ReservationStatus::PENDING->value,
                        ReservationStatus::CONFIRMED->value,
                    ]),
                ],
                'default_payment_method' => [
                    'required',
                    'string',
                    Rule::in([
                        PaymentMethod::CASH->value,
                        PaymentMethod::CARD->value,
                        PaymentMethod::ONLINE->value,
                    ]),
                ],
            ]),

            SettingService::GROUP_NOTIFICATIONS => array_merge($rules, [
                'new_reservations' => ['required', 'boolean'],
                'reservation_updates' => ['required', 'boolean'],
                'payment_notifications' => ['required', 'boolean'],
                'check_in_notifications' => ['required', 'boolean'],
                'check_out_notifications' => ['required', 'boolean'],
                'housekeeping_updates' => ['required', 'boolean'],
                'maintenance_requests' => ['required', 'boolean'],
            ]),

            default => $rules,
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'group.in' => 'Unsupported settings group. Allowed groups are: hotel_profile, general, reservation, notifications.',
            'logo_url.url' => 'The logo URL must be a valid HTTPS URL.',
            'logo_url.starts_with' => 'The logo URL must start with https:// (base64 data URLs are not supported).',
            'default_status.in' => 'Default reservation status must be either pending or confirmed.',
            'default_payment_method.in' => 'Default payment method must be cash, card, or online.',
        ];
    }
}
