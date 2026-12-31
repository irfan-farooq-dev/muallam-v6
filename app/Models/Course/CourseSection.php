<?php

namespace App\Models\Course;

use App\Enums\Course\MaterialKind;
use App\Models\Course\Concerns\MarksCourseContentUpdated;
use Database\Factories\Course\CourseSectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A week, module or chapter of a course.
 */
#[Fillable(['title', 'description', 'sort_order'])]
class CourseSection extends Model
{
    /** @use HasFactory<CourseSectionFactory> */
    use HasFactory;

    use MarksCourseContentUpdated;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * @return HasMany<CourseLecture, $this>
     */
    public function lectures(): HasMany
    {
        return $this->hasMany(CourseLecture::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<CourseQuiz, $this>
     */
    public function quizzes(): HasMany
    {
        return $this->hasMany(CourseQuiz::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<CourseActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(CourseActivity::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The uploaded files of all lectures, in lecture order (links left out).
     *
     * @return Collection<int, LectureMaterial>
     */
    public function files(): Collection
    {
        return $this->lectures->flatMap->materials
            ->filter(fn (LectureMaterial $material): bool => $material->kind === MaterialKind::File && $material->file_path !== null)
            ->values()
            ->toBase();
    }

    protected function contentCourseId(): ?int
    {
        return $this->course_id;
    }
}
