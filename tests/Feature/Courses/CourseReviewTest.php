<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\CourseStatus;
use App\Models\Course\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Site Admin']);
    }

    public function test_only_admins_can_review_courses(): void
    {
        $course = Course::factory()->create(['status' => CourseStatus::PendingReview]);
        $member = User::factory()->create();

        $this->actingAs($member)->get(route('admin.courses.index'))->assertForbidden();
        $this->actingAs($member)->post(route('admin.courses.approve', $course))->assertForbidden();
        $this->actingAs($course->instructor)->post(route('admin.courses.approve', $course))->assertForbidden();
    }

    public function test_the_list_puts_the_review_queue_first_and_can_be_filtered(): void
    {
        Course::factory()->enrolling()->create(['title' => 'Listed course']);
        Course::factory()->create(['title' => 'Waiting course', 'status' => CourseStatus::PendingReview]);
        Course::factory()->for(User::factory()->create(['name' => 'Amina Raza']), 'instructor')->create(['title' => 'Arabic for beginners']);

        $this->actingAs($this->admin)->get(route('admin.courses.index'))
            ->assertOk()
            ->assertSee('1</strong> course waiting for review', false)
            ->assertSeeInOrder(['Waiting course', 'Review']);

        $this->actingAs($this->admin)->get(route('admin.courses.index', ['search' => 'amina']))
            ->assertSee('Arabic for beginners')->assertDontSee('Listed course');

        $this->actingAs($this->admin)->get(route('admin.courses.index', ['status' => 'enrolling']))
            ->assertSee('Listed course')->assertDontSee('Arabic for beginners');
    }

    public function test_approving_lists_the_course_and_tells_the_instructor(): void
    {
        $course = Course::factory()->create(['status' => CourseStatus::PendingReview, 'title' => 'SQL Basics course', 'review_note' => 'Old note']);

        $this->actingAs($this->admin)->get(route('admin.courses.show', $course))->assertOk()->assertSee('Approve and list it');
        $this->actingAs($this->admin)->post(route('admin.courses.approve', $course))->assertRedirect(route('admin.courses.show', $course));

        $course->refresh();
        $this->assertSame(CourseStatus::Enrolling, $course->status);
        $this->assertTrue($course->approvedBy->is($this->admin));
        $this->assertNotNull($course->approved_at);
        $this->assertNull($course->review_note);
        $this->assertSame('Your course “SQL Basics course” was approved and is now listed', $course->instructor->notifications()->sole()->data['message']);
    }

    public function test_sending_back_needs_a_note_and_returns_the_course_to_draft(): void
    {
        $course = Course::factory()->create(['status' => CourseStatus::PendingReview, 'title' => 'SQL Basics course']);

        $this->actingAs($this->admin)->post(route('admin.courses.send-back', $course), ['review_note' => ''])
            ->assertSessionHasErrors(['review_note' => 'Tell the instructor what to change.']);

        $this->actingAs($this->admin)->post(route('admin.courses.send-back', $course), ['review_note' => 'Please describe who the course is for.'])
            ->assertRedirect(route('admin.courses.index'));

        $course->refresh();
        $this->assertSame(CourseStatus::Draft, $course->status);
        $this->assertSame('Please describe who the course is for.', $course->review_note);
        $notification = $course->instructor->notifications()->sole();
        $this->assertSame('Your course “SQL Basics course” needs changes before it can be listed', $notification->data['message']);
        $this->assertSame('Please describe who the course is for.', $notification->data['excerpt']);
    }

    public function test_listed_courses_cannot_be_approved_or_sent_back_again(): void
    {
        $course = Course::factory()->enrolling()->create();

        $this->actingAs($this->admin)->post(route('admin.courses.approve', $course))->assertStatus(409);
        $this->actingAs($this->admin)->post(route('admin.courses.send-back', $course), ['review_note' => 'Too late for this.'])->assertStatus(409);
    }

    public function test_featuring_and_archiving(): void
    {
        $course = Course::factory()->enrolling()->create();

        $this->actingAs($this->admin)->post(route('admin.courses.feature', $course), ['is_featured' => '1']);
        $this->assertTrue($course->fresh()->is_featured);

        $this->actingAs($this->admin)->post(route('admin.courses.archive', $course), ['archived' => '1']);
        $course->refresh();
        $this->assertSame(CourseStatus::Archived, $course->status);
        $this->assertFalse($course->is_featured);

        $this->actingAs($this->admin)->post(route('admin.courses.archive', $course), ['archived' => '0']);
        $this->assertSame(CourseStatus::Enrolling, $course->fresh()->status);

        $neverApproved = Course::factory()->create(['status' => CourseStatus::Archived]);
        $this->actingAs($this->admin)->post(route('admin.courses.archive', $neverApproved), ['archived' => '0']);
        $this->assertSame(CourseStatus::Draft, $neverApproved->fresh()->status);
    }

    public function test_admins_can_edit_any_course_in_the_studio(): void
    {
        $course = Course::factory()->create(['title' => 'Someone else course here']);

        $this->actingAs($this->admin)->get(route('instructor.courses.edit', $course))
            ->assertOk()->assertSee('course as an admin');
    }
}
