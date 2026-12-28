<?php

namespace App\Support;

use Closure;
use Illuminate\Validation\Rules\Password;

class PasswordPolicy
{
    public const MIN_LENGTH = 12;

    public const MAX_LENGTH = 128;

    /**
     * Normalized lowercase list of commonly used / compromised passwords to reject offline.
     *
     * @var list<string>
     */
    private const COMMON_PASSWORDS = [
        '123456789012',
        '1234567890123',
        '12345678901234',
        '123456789012345',
        '1234567890123456',
        'password1234',
        'password12345',
        'password123456',
        'password!123',
        'password2025',
        'password2026',
        'qwerty123456',
        'qwertyuiop12',
        'qwertyuiop123',
        'letmein12345',
        'welcome12345',
        'welcome123456',
        'admin1234567',
        'administrator',
        'administrator1',
        'administrator123',
        'iloveyou1234',
        'changeme1234',
        'changeme12345',
        'resotel12345',
        'resotel123456',
        'resotelpassword',
        'hotelpassword',
        'hoteladmin123',
        'passphrase123',
        'correcthorsebatterystaple',
    ];

    /**
     * Build Laravel validation rules for new passwords and password changes.
     * Enforces a 12-character minimum, supports long passphrases, and rejects common/weak patterns.
     *
     * @return array<int, mixed>
     */
    public static function rules(): array
    {
        return [
            'required',
            'string',
            'confirmed',
            Password::min(self::MIN_LENGTH)->max(self::MAX_LENGTH),
            static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value)) {
                    return;
                }

                $trimmed = trim($value);
                if (mb_strlen($trimmed) < self::MIN_LENGTH) {
                    $fail('The password must be at least '.self::MIN_LENGTH.' non-whitespace characters.');

                    return;
                }

                $normalized = strtolower(preg_replace('/\s+/', '', $trimmed) ?? $trimmed);

                if (in_array($normalized, self::COMMON_PASSWORDS, true)) {
                    $fail('This password is too common. Please choose a stronger password or passphrase.');

                    return;
                }

                // Reject trivial single-character repetition (e.g., "aaaaaaaaaaaa")
                if (preg_match('/^(.)\1+$/u', $normalized) === 1) {
                    $fail('This password is too weak. Please choose a stronger password or passphrase.');
                }
            },
        ];
    }
}
