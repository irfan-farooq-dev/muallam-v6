<?php

namespace App\Enums\Course;

/**
 * An instructor's request to change an approved course's main details: waiting for an admin, then applied or turned
 * down. The instructor can also withdraw it while it waits.
 */
enum ChangeRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for an admin',
            self::Approved => 'Approved',
            self::Rejected => 'Turned down',
            self::Withdrawn => 'Withdrawn',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Withdrawn => 'secondary',
        };
    }
}
