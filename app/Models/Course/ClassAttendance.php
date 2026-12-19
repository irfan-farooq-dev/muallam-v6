<?php

namespace App\Models\Course;

use App\Enums\Course\AttendanceMark;
use Database\Factories\Course\ClassAttendanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A roster student's mark (P/A/L) for one class. A class with marks counts as conducted.
 */
class ClassAttendance extends Model
{
    /** @use HasFactory<ClassAttendanceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => AttendanceMark::class];
    }

    /**
     * @return BelongsTo<CourseClassSession, $this>
     */
    public function classSession(): BelongsTo
    {
        return $this->belongsTo(CourseClassSession::class, 'course_class_session_id');
    }

    /**
     * @return BelongsTo<CourseRosterEntry, $this>
     */
    public function rosterEntry(): BelongsTo
    {
        return $this->belongsTo(CourseRosterEntry::class, 'course_roster_entry_id');
    }
}
