<?php

namespace Database\Factories\Course;

use App\Enums\Course\AttendanceMark;
use App\Models\Course\ClassAttendance;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseRosterEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClassAttendance>
 */
class ClassAttendanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_class_session_id' => CourseClassSession::factory(),
            'course_roster_entry_id' => CourseRosterEntry::factory(),
            'status' => AttendanceMark::Present,
        ];
    }
}
