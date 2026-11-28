<?php

namespace Tests\Feature\Courses;

use App\Models\Course\CourseCategory;
use Database\Seeders\CourseCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseCategorySeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_five_starting_categories_in_order(): void
    {
        $this->seed(CourseCategorySeeder::class);

        $this->assertSame(
            ['Cloud Computing', 'Object-Oriented Programming', 'Databases', 'Arabic Language', 'Quran Learning'],
            CourseCategory::orderBy('sort_order')->pluck('name')->all(),
        );
        $this->assertSame(5, CourseCategory::active()->count());
    }

    public function test_running_it_again_keeps_admins_changes(): void
    {
        $this->seed(CourseCategorySeeder::class);
        CourseCategory::where('slug', 'databases')->update(['name' => 'Databases & SQL', 'sort_order' => 9, 'is_active' => false]);

        $this->seed(CourseCategorySeeder::class);

        $databases = CourseCategory::where('slug', 'databases')->sole();
        $this->assertSame('Databases & SQL', $databases->name);
        $this->assertSame(9, $databases->sort_order);
        $this->assertFalse($databases->is_active);
        $this->assertDatabaseCount('course_categories', 5);
    }
}
