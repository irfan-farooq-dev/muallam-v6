<?php

namespace Database\Factories\Course;

use App\Enums\Course\SamplePosition;
use App\Models\Course\ActivitySamplePaper;
use App\Models\Course\CourseActivity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivitySamplePaper>
 */
class ActivitySamplePaperFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_activity_id' => CourseActivity::factory(),
            'position' => SamplePosition::Highest,
            'file_path' => 'courses/1/samples/'.fake()->uuid().'.jpg',
            'original_name' => 'page-1.jpg',
            'mime_type' => 'image/jpeg',
        ];
    }
}
