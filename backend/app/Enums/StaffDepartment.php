<?php

namespace App\Enums;

enum StaffDepartment: string
{
    case ADMINISTRATION = 'administration';
    case MANAGEMENT = 'management';
    case FRONT_OFFICE = 'front_office';
    case HOUSEKEEPING = 'housekeeping';
    case MAINTENANCE = 'maintenance';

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
            self::ADMINISTRATION => 'Administration',
            self::MANAGEMENT => 'Management',
            self::FRONT_OFFICE => 'Front Office',
            self::HOUSEKEEPING => 'Housekeeping',
            self::MAINTENANCE => 'Maintenance',
        };
    }
}
