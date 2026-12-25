<?php

namespace App\Models\Course;

use Database\Factories\Course\CourseExamMarkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A roster student's marks in an exam of the marks scheme (out of the exam's `out_of`), with the marks of each
 * CLO in `breakdown` ("CLO 1" => 28.5) when the exam has them.
 */
class CourseExamMark extends Model
{
    /** @use HasFactory<CourseExamMarkFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['obtained' => 'decimal:2', 'is_absent' => 'boolean', 'breakdown' => 'array'];
    }

    /**
     * @return BelongsTo<CourseAssessment, $this>
     */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(CourseAssessment::class, 'course_assessment_id');
    }

    /**
     * @return BelongsTo<CourseRosterEntry, $this>
     */
    public function rosterEntry(): BelongsTo
    {
        return $this->belongsTo(CourseRosterEntry::class, 'course_roster_entry_id');
    }
}
