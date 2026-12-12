<?php

namespace App\Enums;

enum PaymentTransactionType: string
{
    case PAYMENT = 'payment';
    case REFUND = 'refund';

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
            self::PAYMENT => 'Payment',
            self::REFUND => 'Refund',
        };
    }
}
