<?php

namespace App\Http\Requests\Guests;

use App\Models\Guest;
use App\Support\GuestValidation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateGuestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('guests.update') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['first_name', 'middle_name', 'last_name', 'address', 'id_type', 'id_number', 'nationality', 'custom_nationality', 'notes'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $normalized[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($this->has('phone') && is_string($this->input('phone'))) {
            $normalized['phone'] = GuestValidation::normalizePhilippineMobile($this->input('phone'));
        }

        if ($this->has('email') && is_string($this->input('email'))) {
            $trimmed = strtolower(trim($this->input('email')));
            $normalized['email'] = $trimmed === '' ? null : $trimmed;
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
        /** @var Guest $guest */
        $guest = $this->route('guest');

        $isOtherNationality = $this->input('nationality') === GuestValidation::NATIONALITY_OTHER;
        $effectiveIdType = $this->exists('id_type')
            ? (is_string($this->input('id_type')) ? $this->input('id_type') : null)
            : $guest->id_type;

        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:100'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'last_name' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => [
                'sometimes',
                'nullable',
                'string',
                'email',
                'max:255',
                Rule::unique('guests', 'email')->ignore($guest->id),
            ],
            'phone' => ['sometimes', 'required', 'string', 'max:30', GuestValidation::philippineMobileRule()],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'id_type' => GuestValidation::idTypeRules(sometimes: true),
            'id_number' => GuestValidation::idNumberRules($effectiveIdType, sometimes: true),
            'nationality' => GuestValidation::nationalityRules(sometimes: true),
            'custom_nationality' => GuestValidation::customNationalityRules($isOtherNationality),
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        /** @var Guest $guest */
        $guest = $this->route('guest');
        $effectiveIdType = $this->exists('id_type')
            ? (is_string($this->input('id_type')) ? $this->input('id_type') : null)
            : $guest->id_type;
        $maxIdLen = GuestValidation::maxIdNumberLength($effectiveIdType);

        return [
            'nationality.in' => 'Selected nationality is not supported. Choose a listed nationality or select Others.',
            'custom_nationality.required' => 'Please specify the guest nationality.',
            'id_type.in' => 'Selected ID type is not supported.',
            'id_number.max' => "ID number may not exceed {$maxIdLen} characters for the selected ID type.",
            'id_number.regex' => 'ID number may only contain letters, numbers, spaces, hyphens (-), slashes (/), and periods (.).',
        ];
    }

    /**
     * @param  string|null  $key
     * @param  mixed  $default
     */
    public function validated($key = null, $default = null): mixed
    {
        $validated = GuestValidation::resolveValidatedNationality(parent::validated());

        if ($key === null) {
            return $validated;
        }

        return data_get($validated, $key, $default);
    }
}
