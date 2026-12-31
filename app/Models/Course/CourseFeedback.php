<?php

namespace App\Models\Course;

use App\Models\User;
use Database\Factories\Course\CourseFeedbackFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One student's answers to the course's feedback form (questions: `FeedbackQuestions`). `respondent_key` makes each
 * student count once, whether they answered in the classroom or by email. Who sent it is only for admins
 * (Admin > Courses > Feedback); instructors get `FeedbackCollector::summary()`, which holds answers alone.
 */
#[Fillable(['respondent_key', 'user_id', 'course_roster_entry_id', 'email', 'is_from_link', 'answers'])]
#[Hidden(['respondent_key', 'user_id', 'course_roster_entry_id', 'email', 'created_at'])]
class CourseFeedback extends Model
{
    /** @use HasFactory<CourseFeedbackFactory> */
    use HasFactory;

    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'course_feedback';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_from_link' => 'boolean',
            'answers' => 'array',
        ];
    }

    /**
     * Fully random: with the default (ordered) ids, the instructor's results would follow the order of answering.
     */
    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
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
}
