<?php

namespace App\Enums\Course;

enum SubmissionStatus: string
{
    case Submitted = 'submitted';
    case Late = 'late';
    case Graded = 'graded';
    case Resubmit = 'resubmit';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Submitted',
            self::Late => 'Submitted late',
            self::Graded => 'Graded',
            self::Resubmit => 'Asked to resubmit',
        };
    }
}
