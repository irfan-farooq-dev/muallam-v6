<?php

namespace App\Models\Course;

use App\Models\Post;
use Database\Factories\Course\CourseLectureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One topic in a section. It can link one of the instructor's blog posts (approved students may read it even if
 * it is private or restricted), carry a meeting link and time, and hold materials.
 */
#[Fillable(['post_id', 'title', 'summary', 'meeting_url', 'scheduled_at', 'is_free_preview', 'sort_order'])]
class CourseLecture extends Model
{
    /** @use HasFactory<CourseLectureFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'is_free_preview' => 'boolean',
            'sort_order' => 'integer',
        ];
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
}
