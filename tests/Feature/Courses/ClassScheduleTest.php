<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\AcademicEventKind;
use App\Enums\Course\ClassSessionStatus;
use App\Models\Course\AcademicTerm;
use App\Models\Course\AcademicTermEvent;
use App\Models\Course\Course;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseSection;
use App\Models\User;
use App\Services\Course\ClassScheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ClassScheduleTest extends TestCase
{
    use RefreshDatabase;

    private AcademicTerm $term;

    private Course $course;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-09-01 09:00:00');

        $this->course = Course::factory()->enrolling()->create(['title' => 'Cloud Computing', 'join_code' => 'CC2026', 'start_date' => '2026-09-07']);
        $this->admin = User::factory()->admin()->create();

        // The PU FCIT Fall 2026 calendar, entered by the course's instructor.
        $this->term = AcademicTerm::factory()->for($this->course->instructor, 'owner')->create(['name' => 'PU FCIT Fall 2026', 'classes_start_on' => '2026-09-07', 'classes_end_on' => '2027-01-01']);
        AcademicTermEvent::factory()->for($this->term, 'term')->create([
            'kind' => AcademicEventKind::MidtermExams, 'title' => 'Mid Term Examination', 'starts_on' => '2026-10-23', 'ends_on' => '2026-10-31', 'blocks_classes' => true,
        ]);
        AcademicTermEvent::factory()->for($this->term, 'term')->create([
            'kind' => AcademicEventKind::Break, 'title' => 'Winter Vacations', 'starts_on' => '2026-12-21', 'ends_on' => '2026-12-25', 'blocks_classes' => true,
        ]);
        AcademicTermEvent::factory()->for($this->term, 'term')->create([
            'kind' => AcademicEventKind::Deadline, 'title' => 'Sessional Finalization in CMS', 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-01', 'blocks_classes' => false,
        ]);

    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function saveTimetable(array $slots = [['weekday' => 2, 'starts_at' => '12:15', 'ends_at' => '14:15'], ['weekday' => 4, 'starts_at' => '12:15', 'ends_at' => '13:15']]): void
    {
        $this->actingAs($this->course->instructor)->put(route('instructor.courses.schedule.timetable', $this->course), [
            'academic_term_id' => $this->term->id, 'slots' => $slots,
        ])->assertSessionHasNoErrors();
    }

    public function test_the_timetable_makes_the_semesters_classes_around_the_calendar(): void
    {
        $this->saveTimetable();

        $sessions = $this->course->classSessions()->get();
        $this->assertCount(34, $sessions);
        $this->assertSame(30, $sessions->where('status', ClassSessionStatus::Scheduled)->count(), 'As on the university plan: 30 lectures.');
        $this->assertSame(['2026-10-27', '2026-10-29', '2026-12-22', '2026-12-24'], $sessions->where('status', ClassSessionStatus::Cancelled)->map(fn ($session) => $session->held_on->toDateString())->values()->all());
        $this->assertSame('Winter Vacations', $sessions->firstWhere(fn ($session) => $session->held_on->toDateString() === '2026-12-22')->note);
        $this->assertSame('13:15:00', $sessions->firstWhere(fn ($session) => $session->held_on->toDateString() === '2026-09-10')->ends_at);

        $plan = app(ClassScheduler::class)->plan($this->course->fresh());
        $this->assertSame(['Before the midterm', 'After the midterm'], array_column($plan, 'label'));
        $this->assertSame([14, 16], array_map(fn (array $group): int => collect($group['rows'])->whereNotNull('number')->count(), $plan));
        $this->assertSame(['2026-12-31', 16, 30], [$plan[1]['rows'][array_key_last($plan[1]['rows'])]['session']->held_on->toDateString(), $plan[1]['rows'][array_key_last($plan[1]['rows'])]['number'], $plan[1]['rows'][array_key_last($plan[1]['rows'])]['overall']]);

        $this->actingAs($this->course->instructor)->get(route('instructor.courses.schedule', $this->course))
            ->assertOk()->assertSee('30 classes: 14 before the midterm, 16 after the midterm')->assertSee('Winter Vacations');

        // Saving again changes nothing.
        $this->saveTimetable();
        $this->assertSame(34, $this->course->classSessions()->count());
    }

    public function test_calendar_changes_cancel_and_restore_classes_but_keep_the_instructors_own_changes(): void
    {
        $this->saveTimetable();
        $calledOff = $this->sessionOn('2026-11-12');
        $this->actingAs($this->course->instructor)->post(route('instructor.courses.schedule.sessions.cancel', [$this->course, $calledOff]), ['note' => 'Teacher at a conference']);
        $moved = $this->sessionOn('2026-11-19');
        $this->actingAs($this->course->instructor)->put(route('instructor.courses.schedule.sessions.update', [$this->course, $moved]), ['held_on' => '2026-11-20', 'starts_at' => '09:00', 'ends_at' => '10:00']);

        // A holiday over the whole week of 9-20 Nov.
        $this->actingAs($this->course->instructor)->post(route('instructor.terms.events.store', $this->term), [
            'kind' => 'holiday', 'title' => 'Sports week', 'starts_on' => '2026-11-09', 'ends_on' => '2026-11-20', 'blocks_classes' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame([ClassSessionStatus::Cancelled, true, 'Sports week'], [$this->sessionOn('2026-11-10')->status, $this->sessionOn('2026-11-10')->cancelled_by_term, $this->sessionOn('2026-11-10')->note]);
        $this->assertSame('Teacher at a conference', $calledOff->fresh()->note);
        $this->assertFalse($moved->fresh()->isCancelled(), 'A class the instructor moved is left alone.');

        $event = $this->term->events()->where('title', 'Sports week')->sole();
        // Admins can correct any term too.
        $this->actingAs($this->admin)->delete(route('instructor.terms.events.destroy', [$this->term, $event]));

        $this->assertFalse($this->sessionOn('2026-11-10')->isCancelled());
        $this->assertTrue($calledOff->fresh()->isCancelled(), 'The instructor called it off themselves.');
    }

    public function test_dropping_a_weekday_removes_its_classes_still_to_come(): void
    {
        $this->saveTimetable();
        Carbon::setTestNow('2026-10-01 09:00:00');

        $this->saveTimetable([['weekday' => 2, 'starts_at' => '12:15', 'ends_at' => '14:15']]);

        $thursdays = $this->course->classSessions()->get()->filter(fn ($session) => $session->held_on->dayOfWeekIso === 4);
        $this->assertSame(['2026-09-10', '2026-09-17', '2026-09-24'], $thursdays->map(fn ($session) => $session->held_on->toDateString())->values()->all(), 'Past classes stay.');
    }

    public function test_a_new_room_or_end_time_reaches_the_classes_unless_set_by_hand(): void
    {
        $this->saveTimetable([['weekday' => 2, 'starts_at' => '12:15', 'ends_at' => '14:15', 'room' => '1']]);
        $byHand = $this->course->classSessions()->where('status', 'scheduled')->firstOrFail();
        $byHand->update(['room' => 'Lab 3']);
        // A class added from an attendance import on that slot's day and time follows it too.
        $imported = $this->course->classSessions()->create(['held_on' => '2026-08-25', 'starts_at' => '12:15:00', 'ends_at' => '14:15:00', 'room' => '1']);

        $this->saveTimetable([['weekday' => 2, 'starts_at' => '12:15', 'ends_at' => '14:00', 'room' => 'Room 1']]);

        $this->assertSame(['Room 1', '14:00:00'], [$imported->fresh()->room, (string) $imported->fresh()->ends_at]);

        $sessions = $this->course->classSessions()->get();
        $this->assertSame(['Lab 3', 'Room 1'], $sessions->pluck('room')->unique()->sort()->values()->all());
        $this->assertSame(1, $sessions->where('room', 'Lab 3')->count());
        $this->assertSame(['14:00:00'], $sessions->pluck('ends_at')->unique()->values()->all());
    }

    public function test_make_up_classes_and_lessons(): void
    {
        $this->saveTimetable();
        $lecture = CourseLecture::factory()->for(CourseSection::factory()->for($this->course), 'section')->create(['title' => 'Virtualization']);
        $otherLecture = CourseLecture::factory()->create();
        $instructor = $this->course->instructor;

        $this->actingAs($instructor)->post(route('instructor.courses.schedule.sessions.store', $this->course), [
            'held_on' => '2026-11-14', 'starts_at' => '10:00', 'ends_at' => '09:00', 'course_lecture_id' => $otherLecture->id,
        ])->assertSessionHasErrorsIn('session', ['ends_at', 'course_lecture_id']);
        $this->actingAs($instructor)->post(route('instructor.courses.schedule.sessions.store', $this->course), [
            'held_on' => '2026-11-14', 'starts_at' => '10:00', 'ends_at' => '12:00', 'course_lecture_id' => $lecture->id, 'note' => 'Make-up for 12 Nov',
        ])->assertSessionHasNoErrors();

        $makeup = CourseClassSession::whereNull('timetable_at')->sole();
        $this->assertTrue($makeup->isMakeup());
        $this->assertTrue($makeup->lecture->is($lecture));

        $this->actingAs($instructor)->delete(route('instructor.courses.schedule.sessions.destroy', [$this->course, $this->sessionOn('2026-11-10')]))->assertStatus(409);
        $this->actingAs($instructor)->delete(route('instructor.courses.schedule.sessions.destroy', [$this->course, $makeup]));
        $this->assertModelMissing($makeup);
    }

    public function test_students_see_the_schedule_and_their_next_class(): void
    {
        $this->saveTimetable();
        $lecture = CourseLecture::factory()->for(CourseSection::factory()->for($this->course), 'section')->create(['title' => 'What is the cloud?']);
        $this->sessionOn('2026-09-08')->update(['course_lecture_id' => $lecture->id]);
        $student = CourseEnrollment::factory()->for($this->course)->approved()->create()->user;

        $this->actingAs($student)->get(route('classroom.show', $this->course))
            ->assertSee('Next classes')->assertSee('Tue 8 Sep')->assertSee(route('classroom.schedule', $this->course), false);
        $this->actingAs($student)->get(route('classroom.schedule', $this->course))
            ->assertOk()->assertSee('Tuesday 8 September, 12:15 – 14:15')->assertSee('What is the cloud?')->assertSee('No class: Mid Term Examination')
            ->assertSee('Sessional Finalization in CMS')->assertDontSee('Call off');

        $this->actingAs(User::factory()->create())->get(route('classroom.schedule', $this->course))->assertForbidden();
        $selfPaced = Course::factory()->enrolling()->selfPaced()->create();
        $this->actingAs($selfPaced->instructor)->get(route('instructor.courses.schedule', $selfPaced))->assertNotFound();
    }

    public function test_without_a_term_the_course_dates_set_the_range(): void
    {
        $this->actingAs($this->course->instructor)->put(route('instructor.courses.schedule.timetable', $this->course), [
            'slots' => [['weekday' => 2, 'starts_at' => '12:15', 'ends_at' => '14:15']],
        ])->assertSessionHasErrorsIn('timetable', 'academic_term_id');

        $this->course->update(['end_date' => '2026-09-30']);
        $this->actingAs($this->course->instructor)->put(route('instructor.courses.schedule.timetable', $this->course), [
            'slots' => [['weekday' => 2, 'starts_at' => '12:15', 'ends_at' => '14:15']],
        ])->assertSessionHasNoErrors();

        $this->assertSame(4, $this->course->classSessions()->count());
    }

    public function test_instructors_own_their_terms_and_can_share_them(): void
    {
        $instructor = $this->course->instructor;
        $colleague = Course::factory()->enrolling()->create(['start_date' => '2026-09-07'])->instructor;
        $colleagueCourse = $colleague->taughtCourses()->sole();

        $this->actingAs($instructor)->post(route('instructor.terms.store'), ['name' => 'Spring 2027', 'classes_start_on' => '2027-01-25', 'classes_end_on' => '2027-01-20'])
            ->assertSessionHasErrors('classes_end_on');
        $this->actingAs($instructor)->post(route('instructor.terms.store', ['course' => $this->course->slug]), ['name' => 'Spring 2027', 'classes_start_on' => '2027-01-25', 'classes_end_on' => '2027-05-21'])
            ->assertRedirect();
        $spring = AcademicTerm::where('name', 'Spring 2027')->sole();
        $this->assertTrue($spring->isOwnedBy($instructor));
        $this->actingAs($instructor)->get(route('instructor.terms.edit', [$spring, 'course' => $this->course->slug]))
            ->assertOk()->assertSee(route('instructor.courses.schedule', $this->course), false);

        // Not shared: the colleague can't change it, see it in their list, or pick it.
        $this->actingAs($colleague)->get(route('instructor.terms.edit', $this->term))->assertForbidden();
        $this->actingAs($colleague)->post(route('instructor.terms.events.store', $this->term), ['kind' => 'holiday', 'title' => 'Hijack', 'starts_on' => '2026-11-02'])->assertForbidden();
        $this->actingAs($colleague)->get(route('instructor.courses.schedule', $colleagueCourse))->assertDontSee('PU FCIT Fall 2026');
        $this->actingAs($colleague)->put(route('instructor.courses.schedule.timetable', $colleagueCourse), ['academic_term_id' => $this->term->id, 'slots' => []])
            ->assertSessionHasErrorsIn('timetable', 'academic_term_id');

        // Shared: they pick it, but still can't change it.
        $this->actingAs($instructor)->put(route('instructor.terms.update', $this->term), [
            'name' => 'PU FCIT Fall 2026', 'classes_start_on' => '2026-09-07', 'classes_end_on' => '2027-01-01', 'is_shared' => '1',
        ])->assertSessionHasNoErrors();
        $this->actingAs($colleague)->get(route('instructor.terms.index'))->assertSee('Shared by other instructors')->assertSee('PU FCIT Fall 2026');
        $this->actingAs($colleague)->get(route('instructor.courses.schedule', $colleagueCourse))->assertSee('shared by '.$instructor->name);
        $this->actingAs($colleague)->put(route('instructor.courses.schedule.timetable', $colleagueCourse), [
            'academic_term_id' => $this->term->id, 'slots' => [['weekday' => 1, 'starts_at' => '08:00', 'ends_at' => '09:30']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(15, $colleagueCourse->classSessions()->where('status', ClassSessionStatus::Scheduled)->count());
        $this->actingAs($colleague)->get(route('instructor.terms.edit', $this->term))->assertForbidden();

        // Admins see every term and can edit any.
        $this->actingAs($this->admin)->get(route('admin.academic-terms.index'))->assertOk()->assertSee('Spring 2027')->assertSee('PU FCIT Fall 2026');
        $this->actingAs($this->admin)->get(route('instructor.terms.edit', $this->term))->assertOk()->assertSee("editing {$instructor->name}'s term as an admin", false);
    }

    public function test_the_admin_review_page_shows_the_class_schedule(): void
    {
        $this->saveTimetable();

        $this->actingAs($this->admin)->get(route('admin.courses.show', $this->course))
            ->assertSee('Class schedule')->assertSee('PU FCIT Fall 2026')->assertSee('Tuesday (12:15 – 14:15)')->assertSee('30 (4 called off)');
    }

    private function sessionOn(string $date): CourseClassSession
    {
        return $this->course->classSessions()->whereDate('held_on', $date)->sole();
    }
}
