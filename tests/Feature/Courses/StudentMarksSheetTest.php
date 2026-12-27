<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\MarksEmailStatus;
use App\Jobs\EmailMarksSheet;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use App\Notifications\StudentMarksSheetNotification;
use App\Services\Course\CourseResults;
use App\Services\Pdf\MarksSheetPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StudentMarksSheetTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private CourseRosterEntry $entry;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->enrolling()->create(['title' => 'Cloud Computing']);
        $this->entry = CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BSEF22M045', 'name' => 'Athar Ali', 'email' => 'bsef22m045@pucit.edu.pk']);
        app(CourseResults::class)->useQuizzesAndLabsScheme($this->course);

        foreach (['Quiz 1' => [8, null], 'Quiz 2' => [0, 'SSI Visit']] as $title => [$marks, $note]) {
            $quiz = CourseActivity::factory()->for($this->course)->create(['activity_type' => 'Quiz', 'title' => $title, 'total_marks' => 10, 'is_published' => true]);
            $quiz->forceFill(['marks_hidden' => true])->save();
            ActivitySubmission::factory()->graded()->for($quiz, 'activity')->create([
                'user_id' => null, 'course_roster_entry_id' => $this->entry->id, 'obtained_marks' => $marks, 'is_absent' => $note !== null, 'absence_note' => $note, 'submitted_at' => null,
            ]);
        }
    }

    private function url(string $action = ''): string
    {
        return route('instructor.courses.results.student'.$action, [$this->course, $this->entry]);
    }

    public function test_the_instructor_sees_and_downloads_a_students_marks_sheet(): void
    {
        $this->actingAs($this->course->instructor)->get(route('instructor.courses.results', $this->course))->assertOk()->assertSee($this->url());
        $this->actingAs($this->course->instructor)->get($this->url())->assertOk()
            ->assertSeeInOrder(['Athar Ali', 'BSEF22M045', 'bsef22m045@pucit.edu.pk', 'Quizzes', '5 / 12.5', 'Quiz 1', '8 / 10', 'Quiz 2', 'Absent (SSI Visit)'])
            ->assertSee('data-hidden-note', false);

        $pdf = $this->actingAs($this->course->instructor)->get($this->url('.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_students_download_their_own_sheet_without_hidden_marks(): void
    {
        $student = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($student)->approved()->create();
        $this->entry->forceFill(['user_id' => $student->id])->save();
        $page = route('classroom.marks', $this->course);
        $pdf = route('classroom.marks.pdf', $this->course);

        // Nothing is shown yet.
        $this->actingAs($student)->get($page)->assertOk()->assertDontSee($pdf);
        $this->actingAs($student)->get($pdf)->assertRedirect($page);

        app(CourseResults::class)->showToStudents($this->course->fresh());
        CourseActivity::where('title', 'Quiz 2')->sole()->forceFill(['marks_hidden' => true])->save();

        $rendered = [];
        $this->mock(MarksSheetPdf::class)->shouldReceive('render')->once()->andReturnUsing(function (array $sheet) use (&$rendered): string {
            $rendered = $sheet;

            return '%PDF-';
        });
        $this->actingAs($student)->get($page)->assertSee($pdf);
        $this->actingAs($student)->get($pdf)->assertOk()->assertDownload('bsef22m045-'.str($this->course->code)->slug().'-marks.pdf')->assertHeader('Content-Type', 'application/pdf');

        $this->assertSame($this->entry->id, $rendered['entry']->id);
        $titles = collect($rendered['result']['row']['parts'])->flatMap(fn (array $part): array => array_column($part['items'], 'title'))->all();
        $this->assertSame(['Quiz 1'], $titles);

        $this->actingAs(User::factory()->create())->get($pdf)->assertForbidden();
    }

    public function test_the_sheet_is_emailed_to_the_student_with_the_pdf(): void
    {
        Notification::fake();

        $this->actingAs($this->course->instructor)->post($this->url('.email'))->assertSessionHas('success', 'Marks sheet sent to bsef22m045@pucit.edu.pk.');

        Notification::assertSentOnDemand(StudentMarksSheetNotification::class, function (StudentMarksSheetNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool {
            $mail = $notification->toMail($notifiable);

            return $notifiable->routes['mail'] === 'bsef22m045@pucit.edu.pk'
                && in_array('Quizzes: 5 / 12.5', $mail->introLines, true)
                && str_starts_with($mail->rawAttachments[0]['data'], '%PDF-');
        });
    }

    public function test_a_verified_account_email_is_used_before_the_roster_email(): void
    {
        Notification::fake();
        $this->entry->forceFill(['user_id' => User::factory()->create(['email' => 'athar@example.com'])->id])->save();
        $this->actingAs($this->course->instructor)->post($this->url('.email'))->assertSessionHas('success', 'Marks sheet sent to athar@example.com.');

        $this->entry->forceFill(['user_id' => User::factory()->unverified()->create()->id])->save();
        $this->actingAs($this->course->instructor)->post($this->url('.email'))->assertSessionHas('success', 'Marks sheet sent to bsef22m045@pucit.edu.pk.');

        $this->entry->forceFill(['user_id' => null, 'email' => null])->save();
        $this->actingAs($this->course->instructor)->post($this->url('.email'))->assertSessionHas('error');
        Notification::assertSentOnDemandTimes(StudentMarksSheetNotification::class, 2);
    }

    public function test_others_can_not_open_or_send_it(): void
    {
        Notification::fake();
        $student = User::factory()->create();
        $this->entry->forceFill(['user_id' => $student->id])->save();

        $this->actingAs($student)->get($this->url())->assertForbidden();
        $this->actingAs($student)->get($this->url('.pdf'))->assertForbidden();
        $this->actingAs($student)->post($this->url('.email'))->assertForbidden();
        Notification::assertNothingSent();

        $other = CourseRosterEntry::factory()->create();
        $this->actingAs($this->course->instructor)->get(route('instructor.courses.results.student', [$this->course, $other]))->assertNotFound();
    }

    public function test_all_students_with_marks_and_an_email_are_emailed_in_the_background(): void
    {
        Notification::fake();
        $quiz = $this->course->activities()->firstOrFail();
        $second = $this->markedStudent($quiz, ['email' => 'second@pucit.edu.pk']);
        $withoutEmail = $this->markedStudent($quiz, ['name' => 'No Email', 'email' => null]);
        $dropped = $this->markedStudent($quiz, ['email' => 'dropped@pucit.edu.pk', 'dropped_on' => now()->subDay()]);
        $withoutMarks = CourseRosterEntry::factory()->for($this->course)->create(['name' => 'No Marks', 'email' => 'nomarks@pucit.edu.pk']);

        $this->actingAs($this->course->instructor)->get(route('instructor.courses.results', $this->course))->assertOk()
            ->assertSeeInOrder(['Email to all students', 'No email address, left out: 1', 'No Email', 'No marks yet, left out: 1', 'No Marks']);
        $this->actingAs($this->course->instructor)->post(route('instructor.courses.results.email-marks', $this->course))->assertSessionHas('success');

        Notification::assertNothingSent();
        $this->assertDatabaseCount('jobs', 2);
        $this->actingAs($this->course->instructor)->get(route('instructor.courses.results', $this->course))->assertSee('Sending: 2 still to go')->assertDontSee('Email to all students');

        $this->workQueue();

        Notification::assertSentOnDemandTimes(StudentMarksSheetNotification::class, 2);
        foreach ([$this->entry, $second] as $entry) {
            $this->assertSame(MarksEmailStatus::Sent, $entry->refresh()->marks_email_status);
            $this->assertNotNull($entry->marks_emailed_at);
        }
        foreach ([$withoutEmail, $dropped, $withoutMarks] as $entry) {
            $this->assertNull($entry->refresh()->marks_email_status);
        }
    }

    public function test_sending_to_all_can_be_stopped(): void
    {
        Notification::fake();
        $this->actingAs($this->course->instructor)->post(route('instructor.courses.results.email-marks', $this->course));
        $this->actingAs($this->course->instructor)->delete(route('instructor.courses.results.email-marks.stop', $this->course))
            ->assertSessionHas('success', 'Stopped. 1 student was not emailed.');

        $this->workQueue();

        Notification::assertNothingSent();
        $this->assertNull($this->entry->refresh()->marks_email_status);
    }

    public function test_only_the_failed_ones_can_be_tried_again(): void
    {
        $second = $this->markedStudent($this->course->activities()->firstOrFail(), ['email' => 'second@pucit.edu.pk', 'marks_email_status' => MarksEmailStatus::Sent]);
        $this->entry->forceFill(['marks_email_status' => MarksEmailStatus::Queued])->save();
        (new EmailMarksSheet($this->course, $this->entry))->failed(null);
        $this->assertSame(MarksEmailStatus::Failed, $this->entry->refresh()->marks_email_status);

        $this->actingAs($this->course->instructor)->get(route('instructor.courses.results', $this->course))->assertSee('Could not be sent: Athar Ali');
        $this->actingAs($this->course->instructor)->post(route('instructor.courses.results.email-marks', $this->course), ['only' => 'failed']);

        $this->assertSame(MarksEmailStatus::Queued, $this->entry->refresh()->marks_email_status);
        $this->assertSame(MarksEmailStatus::Sent, $second->refresh()->marks_email_status);
    }

    public function test_others_can_not_email_the_class(): void
    {
        $this->actingAs(User::factory()->create())->post(route('instructor.courses.results.email-marks', $this->course))->assertForbidden();
        $this->actingAs(User::factory()->create())->delete(route('instructor.courses.results.email-marks.stop', $this->course))->assertForbidden();
        $this->assertDatabaseCount('jobs', 0);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function markedStudent(CourseActivity $quiz, array $attributes): CourseRosterEntry
    {
        $entry = CourseRosterEntry::factory()->for($this->course)->create($attributes);
        ActivitySubmission::factory()->graded()->for($quiz, 'activity')->create(['user_id' => null, 'course_roster_entry_id' => $entry->id, 'obtained_marks' => 5, 'submitted_at' => null]);

        return $entry;
    }

    private function workQueue(): void
    {
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => EmailMarksSheet::QUEUE, '--stop-when-empty' => true])->assertSuccessful();
    }
}
