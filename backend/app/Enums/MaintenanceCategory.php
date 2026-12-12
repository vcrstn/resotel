<?php

namespace App\Enums;

enum MaintenanceCategory: string
{
    case ELECTRICAL = 'electrical';
    case PLUMBING = 'plumbing';
    case AIR_CONDITIONING = 'air_conditioning';
    case FURNITURE = 'furniture';
    case GENERAL = 'general';
    case OTHER = 'other';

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
            self::ELECTRICAL => 'Electrical',
            self::PLUMBING => 'Plumbing',
            self::AIR_CONDITIONING => 'Air Conditioning',
            self::FURNITURE => 'Furniture',
            self::GENERAL => 'General',
            self::OTHER => 'Other',
        };
    }
}
