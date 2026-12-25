<?php

namespace Tests\Feature\Courses;

use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use App\Notifications\StudentMarksSheetNotification;
use App\Services\Course\CourseResults;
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
}
