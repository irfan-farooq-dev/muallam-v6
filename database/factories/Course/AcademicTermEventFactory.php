<?php

namespace Database\Factories\Course;

use App\Enums\Course\AcademicEventKind;
use App\Models\Course\AcademicTerm;
use App\Models\Course\AcademicTermEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcademicTermEvent>
 */
class AcademicTermEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $day = now()->addMonths(2)->toDateString();

        return [
            'academic_term_id' => AcademicTerm::factory(),
            'kind' => AcademicEventKind::Holiday,
            'title' => 'Public holiday',
            'starts_on' => $day,
            'ends_on' => $day,
            'blocks_classes' => true,
        ];
    }
}
