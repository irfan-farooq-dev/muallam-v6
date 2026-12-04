<?php

namespace App\Enums\Course;

/**
 * How a promo code lowers a course fee: a percentage of it, or a fixed amount in the course's currency.
 */
enum PromoDiscountType: string
{
    case Percent = 'percent';
    case Amount = 'amount';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'Percentage off',
            self::Amount => 'Fixed amount off',
        };
    }
}
