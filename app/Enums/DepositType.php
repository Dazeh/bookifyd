<?php

namespace App\Enums;

enum DepositType: string
{
    case None = 'none';
    case Fixed = 'fixed';
    case Percent = 'percent';
    case Full = 'full';

    public function label(): string
    {
        return match ($this) {
            self::None => 'No deposit',
            self::Fixed => 'Fixed amount',
            self::Percent => 'Percentage of price',
            self::Full => 'Full prepayment',
        };
    }
}
