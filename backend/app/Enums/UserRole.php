<?php

namespace App\Enums;

enum UserRole: string
{
    case ADMIN = 'admin';
    case MANAGER = 'manager';
    case FRONT_DESK = 'front_desk';
    case HOUSEKEEPING = 'housekeeping';
    case MAINTENANCE = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::ADMIN => 'System Admin',
            self::MANAGER => 'Front Desk Manager',
            self::FRONT_DESK => 'Front Desk Staff',
            self::HOUSEKEEPING => 'Housekeeping Staff',
            self::MAINTENANCE => 'Maintenance Staff',
        };
    }
}
