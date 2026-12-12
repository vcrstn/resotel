<?php

namespace App\Enums;

enum MaintenanceLocationType: string
{
    case GUEST_ROOM = 'guest_room';
    case COMMON_AREA = 'common_area';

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
            self::GUEST_ROOM => 'Guest Room',
            self::COMMON_AREA => 'Common Area',
        };
    }
}
