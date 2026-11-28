<?php

namespace App\Models\Course;

use App\Enums\Course\MaterialKind;
use Database\Factories\Course\LectureMaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file (stored on the private disk, downloaded through a permission check) or a link, attached to a lecture.
 */
#[Fillable(['title', 'kind', 'file_path', 'url', 'original_name', 'mime_type', 'file_size', 'sort_order'])]
#[Hidden(['file_path'])]
class LectureMaterial extends Model
{
    /** @use HasFactory<LectureMaterialFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => MaterialKind::class,
            'file_size' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CourseLecture, $this>
     */
    public function lecture(): BelongsTo
    {
        return $this->belongsTo(CourseLecture::class, 'course_lecture_id');
    }
}
