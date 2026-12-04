<?php

namespace App\Models\Course;

use Database\Factories\Course\QuizAttemptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A student's go at a quiz. Answers are kept as {question id: [option ids]}; the score and the pass mark used are
 * saved at submission, so later edits to the quiz don't change past results. Set only by the site (not fillable).
 */
class QuizAttempt extends Model
{
    /** @use HasFactory<QuizAttemptFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'score' => 'decimal:2',
            'max_score' => 'decimal:2',
            'percent' => 'integer',
            'passed' => 'boolean',
            'pass_mark' => 'integer',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null;
    }

    /**
     * When time runs out, for a quiz with a time limit.
     */
    public function deadline(): ?Carbon
    {
        $minutes = $this->quiz->time_limit_minutes;

        return $minutes ? $this->started_at->copy()->addMinutes($minutes) : null;
    }

    /**
     * @return BelongsTo<CourseQuiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(CourseQuiz::class, 'course_quiz_id');
    }

    /**
     * @return BelongsTo<CourseEnrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id');
    }
}
