<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseSection;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassroomTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->enrolling()->create(['title' => 'Databases course']);
        $this->student = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($this->student)->approved()->create();
    }

    private function lecture(array $attributes = [], ?CourseSection $section = null): CourseLecture
    {
        return CourseLecture::factory()->for($section ?? CourseSection::factory()->for($this->course)->create(['title' => 'Week 1']), 'section')->create($attributes);
    }

    public function test_only_approved_students_the_instructor_and_admins_enter_the_classroom(): void
    {
        $waiting = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($waiting)->create();

        $this->get(route('classroom.show', $this->course))->assertRedirect(route('login'));
        $this->actingAs($waiting)->get(route('classroom.show', $this->course))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('classroom.show', $this->course))->assertForbidden();
        $this->actingAs($this->student)->get(route('classroom.show', $this->course))->assertOk()->assertSee('No lectures yet.');
        $this->actingAs($this->course->instructor)->get(route('classroom.show', $this->course))->assertOk()->assertSee('Edit syllabus');

        $this->course->forceFill(['status' => CourseStatus::Cancelled])->save();
        $this->actingAs($this->student)->get(route('classroom.show', $this->course))->assertForbidden();
    }

    public function test_the_classroom_opens_the_next_class_with_its_meeting_link_materials_and_reading(): void
    {
        $post = Post::factory()->for($this->course->instructor)->private()->create(['title' => 'Private reading', 'body' => '<p>Normalisation explained.</p>']);
        $section = CourseSection::factory()->for($this->course)->create(['title' => 'Week 1']);
        $this->lecture(['title' => 'Done already', 'scheduled_at' => now()->subWeek(), 'sort_order' => 0], $section);
        $this->lecture([
            'title' => 'Next class', 'scheduled_at' => now()->addDay(), 'sort_order' => 1,
            'meeting_url' => 'https://meet.google.com/abc', 'summary' => 'Bring your laptop.', 'post_id' => $post->id,
        ], $section);

        $this->actingAs($this->student)->get(route('classroom.show', $this->course))
            ->assertOk()
            ->assertSeeInOrder(['Done already', 'Next class'])
            ->assertSee('aria-current="page"', false)
            ->assertSee('Join the class')
            ->assertSee('https://meet.google.com/abc')
            ->assertSee('Bring your laptop.')
            ->assertSee('Private reading')
            ->assertSee('Normalisation explained.', false);
    }

    public function test_a_lecture_of_another_course_is_not_found(): void
    {
        $other = CourseLecture::factory()->create();

        $this->actingAs($this->student)->get(route('classroom.show', [$this->course, $other]))->assertNotFound();
    }

    public function test_approved_students_can_read_private_and_restricted_posts_linked_in_their_course(): void
    {
        $private = Post::factory()->for($this->course->instructor)->private()->create();
        $restricted = Post::factory()->for($this->course->instructor)->restricted()->create();
        $draft = Post::factory()->for($this->course->instructor)->draft()->create();
        $unlinked = Post::factory()->for($this->course->instructor)->private()->create();
        $this->lecture(['post_id' => $private->id]);
        CourseActivity::factory()->for($this->course)->create(['post_id' => $restricted->id]);
        $this->lecture(['post_id' => $draft->id]);

        $this->actingAs($this->student)->get(route('posts.show', $private))->assertOk();
        $this->actingAs($this->student)->get(route('posts.show', $restricted))->assertOk();
        $this->actingAs($this->student)->get(route('posts.show', $draft))->assertNotFound();
        $this->actingAs($this->student)->get(route('posts.show', $unlinked))->assertNotFound();

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get(route('posts.show', $private))->assertNotFound();

        CourseEnrollment::whereBelongsTo($this->student)->update(['status' => EnrollmentStatus::Dropped]);
        $this->actingAs($this->student)->get(route('posts.show', $private))->assertNotFound();
    }

    public function test_my_learning_groups_courses_and_lists_upcoming_classes(): void
    {
        $this->lecture(['title' => 'Tomorrow lecture', 'scheduled_at' => now()->addDay()]);
        $paid = Course::factory()->enrolling()->paid()->create(['title' => 'Paid waiting course']);
        CourseEnrollment::factory()->for($paid)->for($this->student)->create();
        $done = Course::factory()->create(['title' => 'Finished course', 'status' => CourseStatus::Completed]);
        CourseEnrollment::factory()->for($done)->for($this->student)->approved()->create();
        $cancelled = Course::factory()->create(['title' => 'Cancelled course', 'status' => CourseStatus::Cancelled]);
        CourseEnrollment::factory()->for($cancelled)->for($this->student)->create(['status' => EnrollmentStatus::Cancelled, 'note' => 'Too few students.']);

        $this->actingAs($this->student)->get(route('learning.index'))
            ->assertOk()
            ->assertSeeInOrder(['Upcoming classes', 'Tomorrow lecture', 'Current courses', 'Databases course', 'Waiting for approval', 'Paid waiting course', 'Completed', 'Finished course', 'Earlier', 'Cancelled course', 'Too few students.']);

        $this->actingAs($this->student)->get(route('dashboard'))->assertSee(route('learning.index'));
    }
}
