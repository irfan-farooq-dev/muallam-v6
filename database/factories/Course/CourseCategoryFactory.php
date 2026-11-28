<?php

namespace Database\Factories\Course;

use App\Models\Course\CourseCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CourseCategory>
 */
class CourseCategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(2, true));

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => null,
            'sort_order' => 0,
            'is_active' => true,
            'suggested_by' => null,
        ];
    }

    /**
     * Suggested by a member, waiting for an admin.
     */
    public function suggested(?User $member = null): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
            'suggested_by' => $member?->getKey() ?? User::factory(),
        ]);
    }
}
