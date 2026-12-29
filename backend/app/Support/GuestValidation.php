<?php

namespace App\Support;

use Closure;
use Illuminate\Validation\Rule;

final class GuestValidation
{
    public const PHILIPPINE_MOBILE_REGEX = '/^\+639\d{9}$/';

    public const NATIONALITY_OTHER = 'Others';

    /**
     * Predefined nationality dropdown options (kept in sync with frontend).
     *
     * @var list<string>
     */
    public const PREDEFINED_NATIONALITIES = [
        'Filipino',
        'American',
        'British',
        'Canadian',
        'Australian',
        'Japanese',
        'Korean',
        'Chinese',
        'Indian',
    ];

    /**
     * Supported ID types mapped to their maximum allowed ID number length.
     *
     * @var array<string, int>
     */
    public const ID_TYPE_MAX_LENGTHS = [
        'Passport' => 20,
        "Driver's License" => 20,
        'National ID (PhilSys)' => 20,
        'SSS / UMID' => 16,
        'PRC ID' => 15,
        'Voter ID' => 25,
        'Other' => 30,
    ];

    public const DEFAULT_ID_NUMBER_MAX_LENGTH = 30;

    public const ID_NUMBER_REGEX = '/^[A-Za-z0-9\s\-\/.]+$/';

    /**
     * Normalize valid Philippine mobile numbers into canonical +639XXXXXXXXX format.
     *
     * Accepts:
     * - +639XXXXXXXXX (with optional spaces, hyphens, parentheses, or dots)
     * - 639XXXXXXXXX
     * - 09XXXXXXXXX
     * - 9XXXXXXXXX
     *
     * Non-matching inputs are returned trimmed so validation rejects them with a clear error.
     */
    public static function normalizePhilippineMobile(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $compact = preg_replace('/[\s\-().]+/', '', $trimmed) ?? $trimmed;

        if (preg_match('/^\+63(9\d{9})$/', $compact, $matches) === 1) {
            return '+63'.$matches[1];
        }

        if (preg_match('/^63(9\d{9})$/', $compact, $matches) === 1) {
            return '+63'.$matches[1];
        }

        if (preg_match('/^0(9\d{9})$/', $compact, $matches) === 1) {
            return '+63'.$matches[1];
        }

        if (preg_match('/^(9\d{9})$/', $compact, $matches) === 1) {
            return '+63'.$matches[1];
        }

        return $trimmed;
    }

    public static function isValidNormalizedPhilippineMobile(?string $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        return preg_match(self::PHILIPPINE_MOBILE_REGEX, $value) === 1;
    }

    /**
     * Validation rule closure for normalized Philippine mobile numbers.
     */
    public static function philippineMobileRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            if (! is_string($value) || ! self::isValidNormalizedPhilippineMobile($value)) {
                $fail('Enter a valid Philippine mobile number (e.g., +63 9171234567).');
            }
        };
    }

    /**
     * @return list<string>
     */
    public static function allowedNationalityValues(): array
    {
        return [...self::PREDEFINED_NATIONALITIES, self::NATIONALITY_OTHER];
    }

    /**
     * @return array<int, mixed>
     */
    public static function nationalityRules(bool $sometimes = false): array
    {
        $rules = [
            'nullable',
            'string',
            'max:60',
            Rule::in(self::allowedNationalityValues()),
        ];

        return $sometimes ? ['sometimes', ...$rules] : $rules;
    }

    /**
     * @return array<int, mixed>
     */
    public static function customNationalityRules(bool $isOtherSelected): array
    {
        if (! $isOtherSelected) {
            return ['nullable', 'string', 'max:60'];
        }

        return [
            'required',
            'string',
            'min:2',
            'max:60',
            static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value)) {
                    return;
                }

                if (strcasecmp(trim($value), self::NATIONALITY_OTHER) === 0) {
                    $fail('Please enter a specific nationality rather than "Others".');
                }
            },
        ];
    }

    /**
     * Resolve the final stored nationality from validated request data.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function resolveValidatedNationality(array $validated): array
    {
        if (array_key_exists('nationality', $validated) && $validated['nationality'] === self::NATIONALITY_OTHER) {
            $custom = isset($validated['custom_nationality']) && is_string($validated['custom_nationality'])
                ? trim($validated['custom_nationality'])
                : null;
            $validated['nationality'] = ($custom !== null && $custom !== '') ? $custom : null;
        }

        unset($validated['custom_nationality']);

        return $validated;
    }

    /**
     * @return list<string>
     */
    public static function allowedIdTypes(): array
    {
        return array_keys(self::ID_TYPE_MAX_LENGTHS);
    }

    public static function maxIdNumberLength(?string $idType): int
    {
        if ($idType === null || $idType === '') {
            return self::DEFAULT_ID_NUMBER_MAX_LENGTH;
        }

        return self::ID_TYPE_MAX_LENGTHS[$idType] ?? self::DEFAULT_ID_NUMBER_MAX_LENGTH;
    }

    /**
     * @return array<int, mixed>
     */
    public static function idTypeRules(bool $sometimes = false): array
    {
        $rules = [
            'nullable',
            'string',
            'max:30',
            Rule::in(self::allowedIdTypes()),
        ];

        return $sometimes ? ['sometimes', ...$rules] : $rules;
    }

    /**
     * @return array<int, mixed>
     */
    public static function idNumberRules(?string $idType, bool $sometimes = false): array
    {
        $maxLength = self::maxIdNumberLength($idType);

        $rules = [
            'nullable',
            'string',
            "max:{$maxLength}",
            'regex:'.self::ID_NUMBER_REGEX,
        ];

        return $sometimes ? ['sometimes', ...$rules] : $rules;
    }
}
