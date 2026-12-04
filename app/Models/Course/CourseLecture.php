<?php

namespace App\Models\Course;

use App\Models\Course\Concerns\MarksCourseContentUpdated;
use App\Models\Post;
use App\Support\YouTube;
use Database\Factories\Course\CourseLectureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One topic in a section (a lesson in a self-paced course). It can have a YouTube video, link one of the instructor's blog posts (approved students may read it even if
 * it is private or restricted), carry a meeting link and time, and hold materials.
 */
#[Fillable(['post_id', 'title', 'summary', 'video_url', 'duration_minutes', 'meeting_url', 'scheduled_at', 'is_free_preview', 'sort_order'])]
class CourseLecture extends Model
{
    /** @use HasFactory<CourseLectureFactory> */
    use HasFactory;

    use MarksCourseContentUpdated;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'is_free_preview' => 'boolean',
            'sort_order' => 'integer',
            'duration_minutes' => 'integer',
        ];
    }

    /**
     * The lesson video's embed address, or null when there is no (valid) YouTube link.
     */
    public function videoEmbedUrl(): ?string
    {
        return YouTube::embedUrl($this->video_url);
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
     * @return HasMany<LectureMaterial, $this>
     */
    public function materials(): HasMany
    {
        return $this->hasMany(LectureMaterial::class)->orderBy('sort_order')->orderBy('id');
    }

    protected function contentCourseId(): ?int
    {
        return CourseSection::whereKey($this->course_section_id)->value('course_id');
    }
}
