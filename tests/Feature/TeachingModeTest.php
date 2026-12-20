<?php

namespace Tests\Feature;

use App\Enums\Course\CourseStatus;
use App\Models\Course\ClassAttendance;
use App\Models\Course\Course;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseRosterEntry;
use App\Models\Course\CourseSection;
use App\Models\Course\CourseTimetableSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeachingModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_members_who_teach_see_the_teaching_menu_and_they_switch_it_in_profile(): void
    {
        $learner = User::factory()->create();

        $this->actingAs($learner)->get(route('dashboard'))
            ->assertOk()->assertDontSee(route('instructor.courses.index'))->assertSee('Do you teach?')->assertDontSee('Getting started');

        $this->actingAs($learner)->patch(route('profile.teaching.update'), ['teaches_courses' => '1'])
            ->assertRedirect(route('profile.edit').'#teaching');
        $this->assertTrue($learner->fresh()->teachesCourses());
        $this->actingAs($learner)->get(route('dashboard'))
            ->assertSee(route('instructor.courses.index'))->assertSee('Getting started')->assertSee('Create your first course')->assertDontSee('Do you teach?');

        $this->actingAs($learner)->patch(route('profile.teaching.update'), ['teaches_courses' => '0']);
        $this->assertFalse($learner->fresh()->teachesCourses());
        $this->actingAs($learner)->get(route('profile.edit'))->assertSee('I teach courses');
    }

    public function test_creating_a_course_turns_teaching_on(): void
    {
        $member = User::factory()->create();

        $this->assertFalse($member->teachesCourses());
        Course::factory()->for($member, 'instructor')->create();
        $this->assertTrue($member->fresh()->teachesCourses());
    }

    public function test_the_getting_started_steps_follow_the_latest_class(): void
    {
        $course = Course::factory()->create(['title' => 'Cloud Computing', 'status' => CourseStatus::Draft]);
        $instructor = $course->instructor->fresh();

        $this->actingAs($instructor)->get(route('dashboard'))
            ->assertSee('Getting started: Cloud Computing')
            ->assertSee('0 of 6 done')
            ->assertSeeInOrder(['Add your lectures', 'Set the class timetable', 'Add your students', 'Send it for review', 'Take attendance', 'Set the marks scheme']);

        CourseLecture::factory()->for(CourseSection::factory()->for($course), 'section')->create();
        CourseTimetableSlot::factory()->for($course)->create();
        $entry = CourseRosterEntry::factory()->for($course)->create();
        $this->actingAs($instructor)->get(route('dashboard'))->assertSee('3 of 6 done');

        $course->forceFill(['status' => CourseStatus::Enrolling])->save();
        ClassAttendance::factory()->for(CourseClassSession::factory()->for($course), 'classSession')->for($entry, 'rosterEntry')->create();
        CourseAssessment::factory()->for($course)->create();

        $this->actingAs($instructor)->get(route('dashboard'))->assertDontSee('Getting started');
    }
}
