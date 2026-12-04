<?php

namespace App\Models\Course;

use App\Models\User;
use Database\Factories\Course\CourseQuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A question a student asks in the course's Q&A, optionally about one lesson. Everyone in the classroom (students,
 * the instructor, admins) can read and reply; it counts as answered once the instructor (or an admin) replies.
 */
#[Fillable(['title', 'body', 'course_lecture_id'])]
class CourseQuestion extends Model
{
    /** @use HasFactory<CourseQuestionFactory> */
    use HasFactory;

    public const TITLE_MAX = 200;

    public const BODY_MAX = 5000;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'replies_count' => 'integer',
            'answered_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function isAnswered(): bool
    {
        return $this->answered_at !== null;
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Who asked.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The lesson it is about, if any.
     *
     * @return BelongsTo<CourseLecture, $this>
     */
    public function lecture(): BelongsTo
    {
        return $this->belongsTo(CourseLecture::class, 'course_lecture_id');
    }

    /**
     * @return HasMany<CourseQuestionReply, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(CourseQuestionReply::class)->oldest()->oldest('id');
    }
}
