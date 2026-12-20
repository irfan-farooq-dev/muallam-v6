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

/**
 * A task the instructor sets: any label (Assignment, Lab, Quiz, Viva...), marks, a due time and optional submission.
 */
#[Fillable([
    'course_section_id', 'post_id', 'activity_type', 'title', 'instructions', 'total_marks',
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

    protected function contentCourseId(): ?int
    {
        return $this->course_id;
    }
}
