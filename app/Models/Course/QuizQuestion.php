<?php

namespace App\Models\Course;

use App\Enums\Course\QuestionType;
use App\Models\Course\Concerns\MarksCourseContentUpdated;
use Database\Factories\Course\QuizQuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One question of a quiz with its answer options. The explanation is shown after the student submits.
 */
#[Fillable(['type', 'prompt', 'explanation', 'points'])]
class QuizQuestion extends Model
{
    /** @use HasFactory<QuizQuestionFactory> */
    use HasFactory;

    use MarksCourseContentUpdated;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => QuestionType::class,
            'points' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CourseQuiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(CourseQuiz::class, 'course_quiz_id');
    }

    /**
     * @return HasMany<QuizOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(QuizOption::class)->orderBy('sort_order')->orderBy('id');
    }

    protected function contentCourseId(): ?int
    {
        return CourseQuiz::whereKey($this->course_quiz_id)->value('course_id');
    }
}
