<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\CourseStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseCategory;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_listed_courses_appear_featured_first(): void
    {
        Course::factory()->enrolling()->create(['title' => 'Regular course', 'start_date' => now()->addDays(3)]);
        Course::factory()->enrolling()->create(['title' => 'Featured course', 'is_featured' => true, 'start_date' => now()->addDays(30)]);
        Course::factory()->create(['title' => 'Draft course']);
        Course::factory()->create(['title' => 'Waiting course', 'status' => CourseStatus::PendingReview]);
        Course::factory()->create(['title' => 'Archived course', 'status' => CourseStatus::Archived]);

        $this->get(route('courses.index'))
            ->assertOk()
            ->assertSeeInOrder(['Featured course', 'Regular course'])
            ->assertDontSee('Draft course')
            ->assertDontSee('Waiting course')
            ->assertDontSee('Archived course');
    }

    public function test_the_list_filters_by_category_price_and_search(): void
    {
        $arabic = CourseCategory::factory()->create(['name' => 'Arabic Language', 'slug' => 'arabic-language']);
        Course::factory()->enrolling()->for($arabic, 'category')->create(['title' => 'Arabic grammar course']);
        Course::factory()->enrolling()->paid(20, 'USD')->create(['title' => 'Cloud basics course']);

        $this->get(route('courses.index', ['category' => 'arabic-language']))->assertSee('Arabic grammar course')->assertDontSee('Cloud basics course');
        $this->get(route('courses.index', ['price' => 'paid']))->assertSee('Cloud basics course')->assertSee('USD 20')->assertDontSee('Arabic grammar course');
        $this->get(route('courses.index', ['q' => 'grammar']))->assertSee('Arabic grammar course')->assertDontSee('Cloud basics course');
        $this->get(route('courses.index', ['q' => 'nothing like this']))->assertSee('No courses match.');
    }

    public function test_a_course_page_shows_its_details_syllabus_and_instructor(): void
    {
        $instructor = User::factory()->create(['name' => 'Sara Khan', 'bio' => 'I teach databases.', 'is_bio_public' => true]);
        $course = Course::factory()->enrolling()->for($instructor, 'instructor')->paid(5000)->create([
            'title' => 'Relational databases course', 'summary' => 'Tables and keys.', 'min_students' => 5, 'max_students' => 25,
        ]);
        $section = CourseSection::factory()->for($course)->create(['title' => 'Week 1: Tables']);
        CourseLecture::factory()->for($section, 'section')->create(['title' => 'What is a table?', 'is_free_preview' => true]);
        CourseSection::factory()->for($course)->create(['title' => 'Week 2: Keys', 'sort_order' => 2]);

        $this->get(route('courses.show', $course))
            ->assertOk()
            ->assertSee('Relational databases course')
            ->assertSee('PKR 5,000')
            // How many students there are is for the instructor and admins only.
            ->assertDontSee('0 of 25')
            ->assertDontSee('5 students')
            ->assertSeeInOrder(['Syllabus', 'Week 1: Tables', 'What is a table?', 'Free preview'])
            ->assertSee('I teach databases.')
            ->assertSee('Sign in to enrol');
        $this->actingAs(User::factory()->create())->get(route('courses.show', $course))->assertDontSee('Classes start with');
        $this->actingAs($instructor)->get(route('courses.show', $course))->assertSee('0 of 25')->assertSee('5 students');
        $this->actingAs(User::factory()->admin()->create())->get(route('courses.show', $course))->assertSee('0 of 25');
    }

    public function test_unlisted_courses_are_not_found_except_for_their_instructor_and_admins(): void
    {
        $course = Course::factory()->create(['title' => 'Secret draft course']);

        $this->get(route('courses.show', $course))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('courses.show', $course))->assertNotFound();

        $this->actingAs($course->instructor)->get(route('courses.show', $course))
            ->assertOk()->assertSee('Not listed.')->assertSee('noindex', false);
        $this->actingAs(User::factory()->admin()->create())->get(route('courses.show', $course))->assertOk();
    }

    public function test_the_breadcrumbs_stop_at_the_category_so_a_course_named_like_it_is_not_repeated(): void
    {
        $category = CourseCategory::factory()->create(['name' => 'Cloud Computing', 'slug' => 'cloud-computing']);
        $course = Course::factory()->enrolling()->for($category, 'category')->create(['title' => 'Cloud Computing']);

        $breadcrumbs = str($this->get(route('courses.show', $course))->assertOk()->getContent())
            ->between('<nav aria-label="breadcrumb"', '</nav>');

        $this->assertSame(1, substr_count((string) $breadcrumbs, 'Cloud Computing'));
        $this->assertStringContainsString(route('courses.index', ['category' => 'cloud-computing']), (string) $breadcrumbs);
    }

    public function test_the_header_links_to_courses(): void
    {
        $this->get(route('home'))->assertSee('<a href="'.route('courses.index').'"', false);
    }
}
