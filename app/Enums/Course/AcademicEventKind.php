<?php

namespace App\Enums\Course;

/**
 * An entry on a university's semester calendar (Teaching > Academic terms).
 */
enum AcademicEventKind: string
{
    case Break = 'break';
    case Holiday = 'holiday';
    case MidtermExams = 'midterm_exams';
    case FinalExams = 'final_exams';
    case Deadline = 'deadline';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Break => 'Break or vacation',
            self::Holiday => 'Holiday',
            self::MidtermExams => 'Midterm exams',
            self::FinalExams => 'Final exams',
            self::Deadline => 'Deadline',
            self::Other => 'Other event',
        };
    }

    /**
     * Whether no classes are held on its days unless the admin says otherwise.
     */
    public function blocksClassesByDefault(): bool
    {
        return in_array($this, [self::Break, self::Holiday, self::MidtermExams, self::FinalExams], true);
    }

    /**
     * Badge colour (Bootstrap/Sneat "label" tone).
     */
    public function tone(): string
    {
        return match ($this) {
            self::Break, self::Holiday => 'info',
            self::MidtermExams, self::FinalExams => 'warning',
            self::Deadline => 'danger',
            self::Other => 'secondary',
        };
    }
}
