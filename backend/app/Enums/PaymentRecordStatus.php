<?php

namespace App\Enums;

enum PaymentRecordStatus: string
{
    case PENDING = 'pending';
    case COMPLETED = 'completed';
    case VOIDED = 'voided';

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
            self::PENDING => 'Pending',
            self::COMPLETED => 'Completed',
            self::VOIDED => 'Voided',
        };
    }
}
