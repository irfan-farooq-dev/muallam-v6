<?php

namespace App\Enums\Course;

/**
 * A quiz question with one right answer (radio buttons, also true/false), or several (tick all that apply).
 * A "several" question scores only when exactly the right options are ticked.
 */
enum QuestionType: string
{
    case Single = 'single';
    case Multiple = 'multiple';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'One right answer',
            self::Multiple => 'Several right answers',
        };
    }
}
