<?php

namespace App\Models\Course\Concerns;

use App\Models\Course\Course;
use Illuminate\Database\Eloquent\Model;

/**
 * Course content (sections, lessons, materials, quizzes, activities): adding, changing or removing it sets the
 * course's `content_updated_at`, shown as "Last updated" on the course page. The course's own `updated_at` is left
 * alone, since it also changes for reviews and status changes.
 */
trait MarksCourseContentUpdated
{
    public static function bootMarksCourseContentUpdated(): void
    {
        // "updated" only fires when something actually changed.
        static::created(fn (Model $model) => $model->markCourseContentUpdated());
        static::updated(fn (Model $model) => $model->markCourseContentUpdated());
        static::deleted(fn (Model $model) => $model->markCourseContentUpdated());
    }

    /**
     * The id of the course this content belongs to.
     */
    abstract protected function contentCourseId(): ?int;

    protected function markCourseContentUpdated(): void
    {
        $courseId = $this->contentCourseId();

        if ($courseId !== null) {
            Course::query()->whereKey($courseId)->toBase()->update(['content_updated_at' => now()]);
        }
    }
}
