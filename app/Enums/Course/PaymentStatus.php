<?php

namespace App\Enums\Course;

/**
 * A card payment for a course. Pending until Stripe confirms it; expired when the checkout page was left unpaid.
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Expired = 'expired';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting',
            self::Paid => 'Paid',
            self::Failed => 'Failed',
            self::Expired => 'Not completed',
            self::Refunded => 'Refunded',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Paid => 'success',
            self::Failed => 'danger',
            self::Expired => 'secondary',
            self::Refunded => 'info',
        };
    }
}
