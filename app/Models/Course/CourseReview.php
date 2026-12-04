<?php

namespace App\Models\Course;

use App\Models\User;
use Database\Factories\Course\CourseReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's rating (1–5 stars) of a course, with an optional comment and one public reply from the instructor.
 * One per student per course; admins can hide a review. The course keeps the average of visible reviews
 * (`rating_average`, `rating_count`), refreshed by `App\Services\Course\CourseRatings`.
 */
#[Fillable(['rating', 'body'])]
class CourseReview extends Model
{
    /** @use HasFactory<CourseReviewFactory> */
    use HasFactory;

    public const BODY_MAX = 3000;

    public const REPLY_MAX = 2000;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_hidden' => 'boolean',
            'replied_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<CourseReview>  $query
     */
    #[Scope]
    protected function visible(Builder $query): void
    {
        $query->where('is_hidden', false);
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * The student.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
