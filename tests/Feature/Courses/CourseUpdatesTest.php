<?php

namespace Tests\Feature\Courses;

use App\Enums\NotificationKind;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseQuiz;
use App\Models\Course\CourseSection;
use App\Models\Course\CourseUpdate;
use App\Models\Course\LectureMaterial;
use App\Models\Course\QuizQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CourseUpdatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_the_syllabus_sets_last_updated_but_course_details_do_not(): void
    {
        Carbon::setTestNow('2026-11-10 09:00:00');
        $course = Course::factory()->enrolling()->selfPaced()->create();
        $section = CourseSection::factory()->for($course)->create();
        $lecture = CourseLecture::factory()->for($section, 'section')->create();
        $this->assertSame('2026-11-10 09:00:00', $course->fresh()->content_updated_at->format('Y-m-d H:i:s'));

        Carbon::setTestNow('2026-12-01 09:00:00');
        $course->update(['summary' => 'A new summary']);
        $lecture->save(); // nothing changed
        $this->assertSame('2026-11-10', $course->fresh()->content_updated_at->format('Y-m-d'));

        $this->actingAs($course->instructor)->post(route('instructor.courses.sections.store', $course), ['title' => 'Week 2: Keys']);
        $this->assertSame('2026-12-01', $course->fresh()->content_updated_at->format('Y-m-d'));

        foreach ([
            '2026-12-02' => fn () => LectureMaterial::factory()->for($lecture, 'lecture')->create(),
            '2026-12-03' => fn () => QuizQuestion::factory()->withOptions()->for(CourseQuiz::factory()->for($course), 'quiz')->create(),
            '2026-12-04' => fn () => $lecture->delete(),
        ] as $day => $change) {
            Carbon::setTestNow($day.' 09:00:00');
            $change();
            $this->assertSame($day, $course->fresh()->content_updated_at->format('Y-m-d'));
        }

        $this->get(route('courses.show', $course))->assertSee('Last updated')->assertSee('December 2026');
    }

    public function test_the_instructor_posts_an_update_and_students_hear_about_it(): void
    {
        $course = Course::factory()->enrolling()->create(['title' => 'Cloud basics']);
        $student = CourseEnrollment::factory()->for($course)->approved()->create()->user;
        $waiting = CourseEnrollment::factory()->for($course)->create()->user;

        $this->actingAs($course->instructor)->get(route('instructor.courses.updates.index', $course))->assertOk()->assertSee('Post an update');
        $this->actingAs($course->instructor)->post(route('instructor.courses.updates.store', $course), ['title' => '', 'body' => ''])
            ->assertSessionHasErrors(['title', 'body']);

        $this->actingAs($course->instructor)->post(route('instructor.courses.updates.store', $course), [
            'title' => 'Two new lessons on joins', 'body' => "Lessons 7 and 8 cover inner and outer joins.\nEnjoy!", 'notify_students' => '1',
        ])->assertSessionHas('success', 'The update is posted and your students were notified.');

        $update = CourseUpdate::sole();
        $this->assertTrue($update->author->is($course->instructor));
        $notification = $student->notifications()->sole();
        $this->assertSame(NotificationKind::CourseUpdatePosted->value, $notification->data['kind']);
        $this->assertStringContainsString('Two new lessons on joins', $notification->data['message']);
        $this->assertSame(0, $waiting->notifications()->count());

        $this->get(route('courses.show', $course))->assertSee("What's new", false)->assertSee('Two new lessons on joins')->assertSee('Lessons 7 and 8 cover inner and outer joins.<br />', false);
        $this->actingAs($student)->get(route('classroom.show', $course))->assertSee('Two new lessons on joins');
    }

    public function test_updates_can_be_posted_quietly_edited_and_deleted(): void
    {
        $course = Course::factory()->enrolling()->create();
        $student = CourseEnrollment::factory()->for($course)->approved()->create()->user;
        $instructor = $course->instructor;

        $this->actingAs($instructor)->post(route('instructor.courses.updates.store', $course), ['title' => 'Typo fixed', 'body' => 'Lesson 2 had a typo.'])
            ->assertSessionHas('success', 'The update is posted.');
        $this->assertSame(0, $student->notifications()->count());
        $update = CourseUpdate::sole();

        $this->actingAs($instructor)->get(route('instructor.courses.updates.index', [$course, 'edit' => $update->id]))->assertSee('Edit the update')->assertSee('Lesson 2 had a typo.');
        $this->actingAs($instructor)->put(route('instructor.courses.updates.update', [$course, $update]), ['title' => 'Typos fixed', 'body' => 'Lessons 2 and 3.']);
        $this->assertSame('Typos fixed', $update->fresh()->title);

        $this->actingAs($instructor)->delete(route('instructor.courses.updates.destroy', [$course, $update]));
        $this->assertModelMissing($update);
    }

    public function test_only_the_instructor_posts_and_updates_stay_with_their_course(): void
    {
        $course = Course::factory()->enrolling()->create();
        $other = CourseUpdate::factory()->for(Course::factory()->enrolling())->create();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get(route('instructor.courses.updates.index', $course))->assertForbidden();
        $this->actingAs($stranger)->post(route('instructor.courses.updates.store', $course), ['title' => 'Hi', 'body' => 'Hello'])->assertForbidden();
        $this->actingAs($course->instructor)->delete(route('instructor.courses.updates.destroy', [$course, $other]))->assertNotFound();
        $this->assertModelExists($other);
    }
}
