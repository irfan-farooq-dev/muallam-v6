<?php

namespace Database\Factories\Course;

use App\Models\Course\AcademicTerm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcademicTerm>
 */
class AcademicTermFactory extends Factory
{
    /**
     * A 16-week semester starting on a Monday a month from now.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addMonth()->startOfWeek();

        return [
            'name' => 'Fall '.$start->year,
            'institution' => 'Punjab University',
            'classes_start_on' => $start->toDateString(),
            'classes_end_on' => $start->copy()->addWeeks(16)->subDays(3)->toDateString(),
        ];
    }
}
