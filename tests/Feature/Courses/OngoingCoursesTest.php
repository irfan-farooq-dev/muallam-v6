<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseCategory;
use App\Models\Course\CourseEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A class already running elsewhere (e.g. a university course from September to January): a past start date,
 * an end date, joining after classes start, and an invite-only join code.
 */
class OngoingCoursesTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instructor = User::factory()->create(['name' => 'Sara Khan']);
        $this->student = User::factory()->create(['name' => 'Ali Raza']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Cloud Computing at PUCIT',
            'course_category_id' => CourseCategory::factory()->create()->id,
            'summary' => 'The fall semester class.',
            'description' => 'Weekly lectures and labs.',
            'is_free' => '1',
            'currency' => 'PKR',
            'min_students' => 1,
            'start_date' => now()->subMonths(3)->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
            'allows_late_joining' => '1',
            'is_invite_only' => '1',
            'action' => 'save',
        ], $overrides);
    }

    private function inviteOnlyCourse(array $attributes = []): Course
    {
        return Course::factory()->for($this->instructor, 'instructor')->create(array_merge([
            'status' => CourseStatus::InProgress,
            'approved_at' => now(),
            'start_date' => now()->subMonths(3)->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
            'allows_late_joining' => true,
            'join_code' => 'CC2026',
        ], $attributes));
    }

    public function test_an_instructor_can_add_a_course_that_started_months_ago(): void
    {
        $this->actingAs($this->instructor)->post(route('instructor.courses.store'), $this->input())->assertSessionHasNoErrors();

        $course = Course::sole();
        $this->assertTrue($course->start_date->isPast());
        $this->assertSame(now()->addMonth()->toDateString(), $course->end_date->toDateString());
        $this->assertTrue($course->allows_late_joining);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{6}$/', $course->join_code);
    }

    public function test_the_instructor_can_choose_the_join_code_and_it_is_kept_when_editing(): void
    {
        $this->actingAs($this->instructor)->post(route('instructor.courses.store'), $this->input(['join_code' => 'cc 2026']))->assertSessionHasNoErrors();
        $course = Course::sole();
        $this->assertSame('CC2026', $course->join_code);

        $this->actingAs($this->instructor)->put(route('instructor.courses.update', $course), $this->input(['join_code' => '', 'start_date' => $course->start_date->toDateString()]))
            ->assertSessionHasNoErrors();
        $this->assertSame('CC2026', $course->fresh()->join_code);

        $this->actingAs($this->instructor)->put(route('instructor.courses.update', $course), $this->input(['is_invite_only' => '0', 'start_date' => $course->start_date->toDateString()]))
            ->assertSessionHasNoErrors();
        $this->assertNull($course->fresh()->join_code);
    }

    public function test_invite_only_courses_stay_out_of_the_course_list_and_open_with_the_join_link(): void
    {
        $course = $this->inviteOnlyCourse(['title' => 'Cloud Computing at PUCIT']);
        Course::factory()->enrolling()->create(['title' => 'Open SQL course for everyone']);

        $this->get(route('courses.index'))->assertSee('Open SQL course for everyone')->assertDontSee('Cloud Computing at PUCIT');

        $this->get(route('courses.show', $course))->assertNotFound();
        $this->get($course->joinUrl())
            ->assertOk()
            ->assertSee('noindex, nofollow', false)
            ->assertSee('Sign in to enrol')
            ->assertSee("You'll need the join code from your instructor.", false);
    }

    public function test_a_student_joins_with_the_code_after_classes_started(): void
    {
        $course = $this->inviteOnlyCourse();

        $this->actingAs($this->student)->get(route('courses.show', ['course' => $course, 'code' => 'CC2026']))
            ->assertSee('Classes have already started; you can still join and catch up.')
            ->assertSee('value="CC2026"', false);

        $this->actingAs($this->student)->post(route('courses.enroll', $course), ['join_code' => ' cc2026 '])
            ->assertRedirect(route('classroom.show', $course));

        $this->assertSame(EnrollmentStatus::Approved, CourseEnrollment::sole()->status);
    }

    public function test_a_wrong_or_missing_code_is_refused(): void
    {
        $course = $this->inviteOnlyCourse();

        $this->actingAs($this->student)->post(route('courses.enroll', $course), ['join_code' => 'WRONG1'])
            ->assertSessionHasErrors(['join_code' => 'That join code is not right. Ask the instructor for it.']);
        $this->actingAs($this->student)->post(route('courses.enroll', $course))
            ->assertSessionHasErrors(['join_code' => 'Enter the join code from your instructor.']);

        $this->assertDatabaseCount('course_enrollments', 0);
    }

    public function test_without_late_joining_enrolment_closes_when_classes_start(): void
    {
        $course = Course::factory()->create(['status' => CourseStatus::InProgress, 'approved_at' => now()]);

        $this->actingAs($this->student)->post(route('courses.enroll', $course))->assertForbidden();
        $this->actingAs($this->student)->get(route('courses.show', $course))->assertSee('Enrolment is closed');

        $course->forceFill(['allows_late_joining' => true])->save();
        $this->actingAs($this->student)->post(route('courses.enroll', $course))->assertRedirect(route('classroom.show', $course));
    }

    public function test_the_students_page_shows_the_join_link_and_the_dates(): void
    {
        $course = $this->inviteOnlyCourse();

        $this->actingAs($this->instructor)->get(route('instructor.courses.students', $course))
            ->assertOk()
            ->assertSee('Join link for your students')
            ->assertSee($course->joinUrl(), false)
            ->assertSee('CC2026')
            ->assertSee('ends '.$course->end_date->format('j M Y'))
            ->assertDontSee('The start date has passed without enough students');
    }

    public function test_dates_are_shown_as_a_range(): void
    {
        $course = Course::factory()->make(['start_date' => '2026-09-08', 'end_date' => '2027-01-15']);

        $this->assertSame('8 Sep 2026 – 15 Jan 2027', $course->datesLabel());
        $this->assertSame('Starts 8 Sep 2026', $course->forceFill(['end_date' => null])->datesLabel());
    }
}
