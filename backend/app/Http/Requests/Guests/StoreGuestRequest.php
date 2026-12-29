<?php

namespace App\Http\Requests\Guests;

use App\Support\GuestValidation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGuestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('guests.create') ?? false;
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
        $isOtherNationality = $this->input('nationality') === GuestValidation::NATIONALITY_OTHER;
        $idType = is_string($this->input('id_type')) ? $this->input('id_type') : null;

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique('guests', 'email')],
            'phone' => ['required', 'string', 'max:30', GuestValidation::philippineMobileRule()],
            'address' => ['nullable', 'string', 'max:255'],
            'id_type' => GuestValidation::idTypeRules(),
            'id_number' => GuestValidation::idNumberRules($idType),
            'nationality' => GuestValidation::nationalityRules(),
            'custom_nationality' => GuestValidation::customNationalityRules($isOtherNationality),
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $idType = is_string($this->input('id_type')) ? $this->input('id_type') : null;
        $maxIdLen = GuestValidation::maxIdNumberLength($idType);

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
