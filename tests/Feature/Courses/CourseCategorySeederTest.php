<?php

namespace Tests\Feature\Courses;

use App\Models\Course\CourseCategory;
use Database\Seeders\CourseCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseCategorySeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_six_starting_categories_in_order(): void
    {
        $this->seed(CourseCategorySeeder::class);

        $this->assertSame(
            ['Programming & Software', 'Cloud & Infrastructure', 'Data & AI', 'Quran & Islamic Studies', 'Languages', 'Personal & Professional Skills'],
            CourseCategory::orderBy('sort_order')->pluck('name')->all(),
        );
        $this->assertSame(
            ['programming-software', 'cloud-infrastructure', 'data-ai', 'quran-islamic-studies', 'languages', 'personal-professional-skills'],
            CourseCategory::orderBy('sort_order')->pluck('slug')->all(),
        );
        $this->assertSame(6, CourseCategory::active()->count());
    }

    public function test_running_it_again_keeps_admins_changes(): void
    {
        $this->seed(CourseCategorySeeder::class);
        CourseCategory::where('slug', 'data-ai')->update(['name' => 'Data, SQL & AI', 'sort_order' => 9, 'is_active' => false]);

        $this->seed(CourseCategorySeeder::class);

        $data = CourseCategory::where('slug', 'data-ai')->sole();
        $this->assertSame('Data, SQL & AI', $data->name);
        $this->assertSame(9, $data->sort_order);
        $this->assertFalse($data->is_active);
        $this->assertDatabaseCount('course_categories', 6);
    }
}
