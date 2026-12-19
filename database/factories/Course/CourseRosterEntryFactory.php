<?php

namespace Database\Factories\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseRosterEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseRosterEntry>
 */
class CourseRosterEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'roll_number' => 'BITF23M'.fake()->unique()->numerify('###'),
            'name' => mb_strtoupper(fake()->name()),
            'email' => fake()->unique()->safeEmail(),
        ];
    }

    public function dropped(string $on = '2026-10-01'): static
    {
        return $this->state(['dropped_on' => $on, 'drop_reason' => 'Withdrew from the course']);
    }
}
