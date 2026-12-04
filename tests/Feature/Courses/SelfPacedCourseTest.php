<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\CourseDeliveryMode;
use App\Enums\Course\CourseStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseCategory;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseSection;
use App\Models\Course\LectureProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class SelfPacedCourseTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $student;

    private CourseEnrollment $enrollment;

    /**
     * @var Collection<int, CourseLecture>
     */
    private Collection $lectures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->selfPaced()->enrolling()->create(['title' => 'Claude Code for beginners']);
        $first = CourseSection::factory()->for($this->course)->create(['title' => 'Getting started', 'sort_order' => 1]);
        $second = CourseSection::factory()->for($this->course)->create(['title' => 'Going further', 'sort_order' => 2]);
        $this->lectures = collect([
            CourseLecture::factory()->for($first, 'section')->create(['title' => 'Installing', 'sort_order' => 1, 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'duration_minutes' => 12]),
            CourseLecture::factory()->for($first, 'section')->create(['title' => 'First prompt', 'sort_order' => 2, 'duration_minutes' => 8]),
            CourseLecture::factory()->for($second, 'section')->create(['title' => 'Hooks', 'sort_order' => 1]),
            CourseLecture::factory()->for($second, 'section')->create(['title' => 'Subagents', 'sort_order' => 2]),
        ]);
        $this->student = User::factory()->create();
        $this->enrollment = CourseEnrollment::factory()->for($this->course)->for($this->student)->approved()->create();
    }

    public function test_a_self_paced_course_drops_dates_and_student_limits(): void
    {
        $instructor = User::factory()->create();
        $category = CourseCategory::factory()->create();

        $this->actingAs($instructor)->post(route('instructor.courses.store'), [
            'delivery_mode' => 'self_paced',
            'title' => 'Learn SQL at your own pace',
            'code' => 'sql-1',
            'course_category_id' => $category->id,
            'summary' => 'Short lessons with videos.',
            'description' => 'Everything about SQL.',
            'is_free' => '1',
            'currency' => 'PKR',
            'min_students' => 5,
            'max_students' => 30,
            'start_date' => now()->addMonth()->toDateString(),
            'allows_late_joining' => '1',
            'action' => 'submit',
        ])->assertSessionHasNoErrors();

        $course = Course::where('code', 'SQL-1')->sole();
        $this->assertSame(CourseDeliveryMode::SelfPaced, $course->delivery_mode);
        $this->assertSame(CourseStatus::PendingReview, $course->status, 'No start date is needed before review.');
        $this->assertNull($course->start_date);
        $this->assertNull($course->max_students);
        $this->assertSame(1, $course->min_students);
        $this->assertFalse($course->allows_late_joining);
    }

    public function test_it_takes_students_while_open_and_reads_as_self_paced(): void
    {
        $this->course->forceFill(['status' => CourseStatus::InProgress])->save();

        $this->assertTrue($this->course->acceptsEnrollments());
        $this->assertSame('Self-paced', $this->course->datesLabel());

        $this->get(route('courses.show', $this->course))
            ->assertOk()
            ->assertSee('Self-paced')
            ->assertSee('20 min')
            ->assertDontSee('Classes start with');

        $this->get(route('courses.index', ['format' => 'self_paced']))->assertSee('Claude Code for beginners');
        $this->get(route('courses.index', ['format' => 'instructor_led']))->assertDontSee('Claude Code for beginners');
    }

    public function test_lesson_videos_are_youtube_links_and_self_paced_lessons_have_no_class_time(): void
    {
        $section = $this->course->sections()->first();
        $url = route('instructor.courses.lectures.store', [$this->course, $section]);

        $this->actingAs($this->course->instructor)->post($url, ['form' => 'new', 'title' => 'Bad video', 'video_url' => 'https://vimeo.com/1234'])
            ->assertSessionHasErrorsIn('lecture', ['video_url' => 'Paste a YouTube video link (unlisted videos work).']);

        $this->actingAs($this->course->instructor)->post($url, [
            'form' => 'new', 'title' => 'Good video', 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'duration_minutes' => '15',
            'meeting_url' => 'https://meet.google.com/abc', 'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();

        $lecture = CourseLecture::where('title', 'Good video')->sole();
        $this->assertSame(15, $lecture->duration_minutes);
        $this->assertNull($lecture->meeting_url);
        $this->assertNull($lecture->scheduled_at);
    }

    public function test_the_classroom_plays_the_video_and_remembers_where_the_student_was(): void
    {
        $this->actingAs($this->student)->get(route('classroom.show', $this->course))
            ->assertOk()
            ->assertSee('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('Mark as done and continue');

        $this->actingAs($this->student)->get(route('classroom.show', [$this->course, $this->lectures[2]]))->assertOk();
        $this->assertTrue($this->enrollment->fresh()->lastLecture->is($this->lectures[2]));

        $this->actingAs($this->student)->get(route('classroom.show', $this->course))
            ->assertOk()
            ->assertViewHas('lecture', fn (CourseLecture $lecture): bool => $lecture->is($this->lectures[2]));

        $this->actingAs($this->student)->get(route('learning.index'))->assertSee('Continue');
    }

    public function test_students_mark_lessons_done_and_see_their_progress(): void
    {
        $this->actingAs($this->student)->post(route('classroom.lectures.complete', [$this->course, $this->lectures[0]]))
            ->assertRedirect(route('classroom.show', [$this->course, $this->lectures[1]]));
        $this->actingAs($this->student)->post(route('classroom.lectures.complete', [$this->course, $this->lectures[0]]));
        $this->assertSame(1, LectureProgress::count(), 'Marking twice keeps one row.');

        $this->actingAs($this->student)->get(route('classroom.show', [$this->course, $this->lectures[0]]))
            ->assertSee('1 of 4 lessons')
            ->assertSee("You've finished this lesson", false);
        $this->actingAs($this->student)->get(route('courses.show', $this->course))->assertSee('25%');
        $this->actingAs($this->course->instructor)->get(route('instructor.courses.students', $this->course))
            ->assertSee('1/4')
            ->assertDontSee('Start classes')
            ->assertSee('Close to new students');

        $this->actingAs($this->student)->delete(route('classroom.lectures.incomplete', [$this->course, $this->lectures[0]]))->assertRedirect();
        $this->assertSame(0, LectureProgress::count());
    }

    public function test_only_enrolled_students_track_progress_and_only_for_lessons_of_the_course(): void
    {
        $this->actingAs($this->course->instructor)->post(route('classroom.lectures.complete', [$this->course, $this->lectures[0]]))->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('classroom.lectures.complete', [$this->course, $this->lectures[0]]))->assertForbidden();

        $otherLecture = CourseLecture::factory()->create();
        $this->actingAs($this->student)->post(route('classroom.lectures.complete', [$this->course, $otherLecture]))->assertNotFound();

        $this->assertSame(0, LectureProgress::count());
    }

    public function test_the_instructor_closes_it_to_new_students_without_starting_classes(): void
    {
        $this->actingAs($this->course->instructor)->post(route('instructor.courses.start', $this->course))->assertStatus(409);

        $this->actingAs($this->course->instructor)->post(route('instructor.courses.complete', $this->course))
            ->assertSessionHas('success', 'The course is closed to new students. Enrolled students keep their access to the classroom.');

        $this->assertSame(CourseStatus::Completed, $this->course->fresh()->status);
        $this->assertFalse($this->course->fresh()->acceptsEnrollments());
        $this->actingAs($this->student)->get(route('classroom.show', $this->course))->assertOk();
    }
}
