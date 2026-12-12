<?php

namespace App\Enums;

enum HousekeepingTaskType: string
{
    case CLEANING = 'cleaning';
    case ROOM_PREPARATION = 'room_preparation';
    case INSPECTION = 'inspection';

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
            self::CLEANING => 'Cleaning',
            self::ROOM_PREPARATION => 'Room Preparation',
            self::INSPECTION => 'Inspection',
        };
    }
}
