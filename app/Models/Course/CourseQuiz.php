<?php

namespace App\Models\Course;

use App\Models\Course\Concerns\MarksCourseContentUpdated;
use Database\Factories\Course\CourseQuizFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A multiple-choice quiz at the end of a section, or the course's final quiz (no section). Students pass with the
 * course's pass mark; required quizzes count towards finishing the course.
 */
#[Fillable(['course_section_id', 'title', 'description', 'is_required', 'is_published', 'time_limit_minutes', 'max_attempts', 'shuffle_questions'])]
class CourseQuiz extends Model
{
    /** @use HasFactory<CourseQuizFactory> */
    use HasFactory;

    use MarksCourseContentUpdated;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'is_published' => 'boolean',
            'time_limit_minutes' => 'integer',
            'max_attempts' => 'integer',
            'shuffle_questions' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function isFinal(): bool
    {
        return $this->course_section_id === null;
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * @return BelongsTo<CourseSection, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'course_section_id');
    }

    /**
     * @return HasMany<QuizQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<QuizAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    protected function contentCourseId(): ?int
    {
        return $this->course_id;
    }
}
