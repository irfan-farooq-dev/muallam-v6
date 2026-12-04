<?php

namespace App\Models\Course;

use Database\Factories\Course\LectureProgressFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One lesson a student marked as done. One row per enrolment per lecture.
 */
#[Fillable(['course_lecture_id', 'completed_at'])]
class LectureProgress extends Model
{
    /** @use HasFactory<LectureProgressFactory> */
    use HasFactory;

    protected $table = 'lecture_progress';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CourseEnrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id');
    }

    /**
     * @return BelongsTo<CourseLecture, $this>
     */
    public function lecture(): BelongsTo
    {
        return $this->belongsTo(CourseLecture::class, 'course_lecture_id');
    }
}
