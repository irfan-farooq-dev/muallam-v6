<?php

namespace App\Models\Course;

use App\Models\Course\Concerns\MarksCourseContentUpdated;
use App\Models\Post;
use Database\Factories\Course\CourseActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A task the instructor sets: any label (Assignment, Lab, Quiz, Viva...), marks, a due time and optional submission.
 */
#[Fillable([
    'course_section_id', 'course_class_session_id', 'post_id', 'activity_type', 'title', 'instructions', 'total_marks',
    'requires_submission', 'submission_link', 'due_at', 'allow_late', 'is_published', 'sort_order',
])]
#[Hidden(['attachment_path'])]
class CourseActivity extends Model
{
    /** @use HasFactory<CourseActivityFactory> */
    use HasFactory;

    use MarksCourseContentUpdated;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_marks' => 'decimal:2',
            'requires_submission' => 'boolean',
            'allow_late' => 'boolean',
            'is_published' => 'boolean',
            // Marks entered but not shown to students yet (after an import).
            'marks_hidden' => 'boolean',
            'due_at' => 'datetime',
            'sort_order' => 'integer',
        ];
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
     * The class it is held in, if the instructor chose one (highlighted on the attendance sheet).
     *
     * @return BelongsTo<CourseClassSession, $this>
     */
    public function classSession(): BelongsTo
    {
        return $this->belongsTo(CourseClassSession::class, 'course_class_session_id');
    }

    /**
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /**
     * @return HasMany<ActivitySubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(ActivitySubmission::class);
    }

    /**
     * @return HasMany<ActivitySamplePaper, $this>
     */
    public function samplePapers(): HasMany
    {
        return $this->hasMany(ActivitySamplePaper::class)->orderBy('id');
    }

    public function isPastDue(): bool
    {
        return $this->due_at !== null && $this->due_at->isPast();
    }

    /**
     * Recorded afterwards: its due time has passed or, without one, its class was on an earlier day.
     */
    public function wasAlreadyHeld(): bool
    {
        return $this->due_at !== null ? $this->isPastDue() : (bool) $this->classSession?->held_on->lt(today());
    }

    /**
     * How types are compared: "Labs", "lab" and " Lab" are the same type.
     */
    public static function typeKey(string $type): string
    {
        return Str::singular(mb_strtolower(Str::squish($type)));
    }

    /**
     * Done at home (assignments, projects, homework): its due day can be a Sunday or a holiday, so it says nothing
     * about a class.
     */
    public function isTakeHome(): bool
    {
        return preg_match('/\b(assignment|project|homework)/', mb_strtolower($this->activity_type)) === 1;
    }

    /**
     * The Bootstrap icon for its type (free text, so matched by word).
     */
    public function typeIcon(): string
    {
        $type = mb_strtolower($this->activity_type);

        return match (true) {
            preg_match('/\blabs?\b/', $type) === 1 => 'bi-pc-display',
            str_contains($type, 'quiz') => 'bi-patch-question',
            str_contains($type, 'assignment') => 'bi-file-earmark-text',
            str_contains($type, 'viva') => 'bi-mic',
            str_contains($type, 'project') => 'bi-kanban',
            str_contains($type, 'presentation') => 'bi-easel',
            default => 'bi-star',
        };
    }

    protected function contentCourseId(): ?int
    {
        return $this->course_id;
    }
}
