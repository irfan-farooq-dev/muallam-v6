<?php

namespace Database\Factories\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseTimetableSlot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseTimetableSlot>
 */
class CourseTimetableSlotFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'weekday' => 2,
            'starts_at' => '12:15:00',
            'ends_at' => '14:15:00',
            'room' => null,
        ];
    }
}
