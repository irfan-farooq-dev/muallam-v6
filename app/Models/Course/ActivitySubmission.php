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
 * In a university class it also belongs to the student's roster row, so a student who never signed up can
 * still be given marks (`user_id` empty until they join).
 */
#[Fillable(['submission_text'])]
#[Hidden(['file_path'])]
class ActivitySubmission extends Model
{
    /** @use HasFactory<ActivitySubmissionFactory> */
    use HasFactory;

    /**
     * Work by a member on a class roster is filed under their roster row too.
     */
    protected static function booted(): void
    {
        static::saving(function (ActivitySubmission $submission): void {
            // The comment says why the student was absent; it goes once they have a mark.
            if (! $submission->is_absent) {
                $submission->absence_note = null;
            }

            if ($submission->course_roster_entry_id === null && $submission->user_id !== null) {
                $submission->course_roster_entry_id = CourseRosterEntry::query()
                    ->where('user_id', $submission->user_id)
                    ->whereIn('course_id', CourseActivity::query()->whereKey($submission->course_activity_id)->select('course_id'))
                    ->value('id');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubmissionStatus::class,
            'obtained_marks' => 'decimal:2',
            'is_absent' => 'boolean',
            'submitted_at' => 'datetime',
            'graded_at' => 'datetime',
        ];
    }

    /**
     * What the student may see: while the activity's marks are hidden, work they handed in shows without its
     * marks and feedback, and a mark given without any work doesn't show at all.
     */
    public function forStudent(CourseActivity $activity): ?self
    {
        if (! $activity->marks_hidden || $this->status !== SubmissionStatus::Graded) {
            return $this;
        }

        if ($this->submitted_at === null) {
            return null;
        }

        return (clone $this)->forceFill(['status' => SubmissionStatus::Submitted, 'obtained_marks' => null, 'is_absent' => false, 'absence_note' => null, 'feedback' => null]);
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
     * @return BelongsTo<CourseRosterEntry, $this>
     */
    public function rosterEntry(): BelongsTo
    {
        return $this->belongsTo(CourseRosterEntry::class, 'course_roster_entry_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function gradedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }
}
