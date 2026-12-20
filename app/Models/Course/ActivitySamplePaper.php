<?php

namespace App\Models\Course;

use App\Enums\Course\SamplePosition;
use Database\Factories\Course\ActivitySamplePaperFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A photo (or PDF) of one sample paper of an activity, the highest, an average or the lowest, and whose it is.
 * Files are on the private disk, seen only by the instructor and admins.
 */
#[Fillable(['course_roster_entry_id', 'position', 'file_path', 'original_name', 'mime_type'])]
#[Hidden(['file_path'])]
class ActivitySamplePaper extends Model
{
    /** @use HasFactory<ActivitySamplePaperFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => SamplePosition::class];
    }

    /**
     * @return BelongsTo<CourseActivity, $this>
     */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(CourseActivity::class, 'course_activity_id');
    }

    /**
     * @return BelongsTo<CourseRosterEntry, $this>
     */
    public function rosterEntry(): BelongsTo
    {
        return $this->belongsTo(CourseRosterEntry::class, 'course_roster_entry_id');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }
}
