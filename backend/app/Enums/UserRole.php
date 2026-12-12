<?php

namespace App\Enums;

enum UserRole: string
{
    case ADMIN = 'admin';
    case MANAGER = 'manager';
    case FRONT_DESK = 'front_desk';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::ADMIN => 'System Admin',
            self::MANAGER => 'Front Desk Manager',
            self::FRONT_DESK => 'Front Desk Staff',
        };
    }
}
