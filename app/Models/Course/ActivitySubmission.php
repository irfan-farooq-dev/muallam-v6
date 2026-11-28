<?php

namespace App\Models\Course;

use App\Enums\Course\SubmissionStatus;
use App\Models\User;
use Database\Factories\Course\ActivitySubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's work for an activity and, once marked, its grade and feedback. One per student per activity.
 */
#[Fillable(['submission_text'])]
#[Hidden(['file_path'])]
class ActivitySubmission extends Model
{
    /** @use HasFactory<ActivitySubmissionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubmissionStatus::class,
            'obtained_marks' => 'decimal:2',
            'submitted_at' => 'datetime',
            'graded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CourseActivity, $this>
     */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(CourseActivity::class, 'course_activity_id');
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function gradedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }
}
