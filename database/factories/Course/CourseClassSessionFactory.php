<?php

namespace Database\Factories\Course;

use App\Enums\Course\ClassSessionStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseClassSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseClassSession>
 */
class CourseClassSessionFactory extends Factory
{
    /**
     * A make-up class next week (no timetable time).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'held_on' => now()->addWeek()->toDateString(),
            'starts_at' => '12:15:00',
            'ends_at' => '14:15:00',
            'status' => ClassSessionStatus::Scheduled,
        ];
    }

    public function cancelled(): static
    {
        return $this->state(['status' => ClassSessionStatus::Cancelled, 'note' => 'Called off']);
    }
}
