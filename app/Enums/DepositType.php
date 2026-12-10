<?php

namespace App\Enums;

enum DepositType: string
{
    case None = 'none';
    case Fixed = 'fixed';
    case Percent = 'percent';
    case Full = 'full';
    case Card = 'card';     // nothing taken: a card is saved, for no-show and late fees (App\Services\BookingFees)

    public function label(): string
    {
        return match ($this) {
            self::None => 'No deposit',
            self::Fixed => 'Fixed amount',
            self::Percent => 'Percentage of price',
            self::Full => 'Full prepayment',
            self::Card => 'Save card only',
        };
    }
}
