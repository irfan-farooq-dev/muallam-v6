<?php

namespace App\Models\Course;

use App\Enums\Course\MarksEmailStatus;
use App\Models\User;
use App\Services\Course\ActivityMarks;
use Database\Factories\Course\CourseRosterEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A student on a university class's roster (from the university's list): roll number, name and email. Students
 * are on it before they sign up; when a member with that email joins the course, the row is linked to them.
 * Dropped students keep their row; they need no attendance (their row on the sheet shows dashes).
 */
#[Fillable(['roll_number', 'name', 'email'])]
class CourseRosterEntry extends Model
{
    /** @use HasFactory<CourseRosterEntryFactory> */
    use HasFactory;

    public const ROLL_NUMBER_MAX = 30;

    public const NAME_MAX = 150;

    /**
     * Marks given to the row before the student joined become theirs, and the other way round.
     */
    protected static function booted(): void
    {
        static::saved(function (CourseRosterEntry $entry): void {
            if ($entry->wasChanged('user_id') || ($entry->wasRecentlyCreated && $entry->user_id !== null)) {
                app(ActivityMarks::class)->entryLinkChanged($entry, $entry->wasRecentlyCreated ? null : $entry->getOriginal('user_id'));
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['dropped_on' => 'immutable_date', 'marks_email_status' => MarksEmailStatus::class, 'marks_emailed_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * The member account, once the student joined the course.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ClassAttendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(ClassAttendance::class);
    }

    public function isDropped(): bool
    {
        return $this->dropped_on !== null;
    }

    /**
     * Roll numbers are kept in capitals without extra spaces ("BITF23M001").
     */
    public static function normalizeRollNumber(string $rollNumber): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/', '', $rollNumber));
    }

    /**
     * "BSEF22M014", not a total or average row at the bottom of a sheet.
     */
    public static function looksLikeRollNumber(string $rollNumber): bool
    {
        return mb_strlen($rollNumber) <= self::ROLL_NUMBER_MAX && preg_match('/^(?=(.*\d){3})[A-Z0-9][A-Z0-9\/_-]{3,}$/', $rollNumber) === 1;
    }

    public static function normalizeEmail(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' ? null : $email;
    }
}
