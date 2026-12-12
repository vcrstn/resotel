<?php

namespace App\Enums;

enum RoomStatus: string
{
    case AVAILABLE = 'available';
    case OCCUPIED = 'occupied';
    case CLEANING = 'cleaning';
    case MAINTENANCE = 'maintenance';
    case INACTIVE = 'inactive';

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
            self::AVAILABLE => 'Available',
            self::OCCUPIED => 'Occupied',
            self::CLEANING => 'Cleaning',
            self::MAINTENANCE => 'Maintenance',
            self::INACTIVE => 'Inactive',
        };
    }
}
