<?php

namespace Database\Factories\Course;

use App\Enums\Course\MaterialKind;
use App\Models\Course\CourseLecture;
use App\Models\Course\LectureMaterial;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LectureMaterial>
 */
class LectureMaterialFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_lecture_id' => CourseLecture::factory(),
            'title' => 'Slides: '.rtrim(fake()->sentence(3), '.'),
            'kind' => MaterialKind::File,
            'file_path' => 'courses/materials/'.fake()->uuid().'.pdf',
            'url' => null,
            'original_name' => 'slides.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => fake()->numberBetween(20_000, 4_000_000),
            'sort_order' => 0,
        ];
    }

    public function link(string $url = 'https://github.com/muallam/examples'): static
    {
        return $this->state(fn (): array => [
            'kind' => MaterialKind::Link,
            'file_path' => null,
            'url' => $url,
            'original_name' => null,
            'mime_type' => null,
            'file_size' => null,
        ]);
    }
}
