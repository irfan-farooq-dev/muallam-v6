<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\SubmissionStatus;
use App\Enums\NotificationKind;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ActivitiesTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $instructor;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->instructor = User::factory()->create(['name' => 'Sara Khan']);
        $this->course = Course::factory()->for($this->instructor, 'instructor')->enrolling()->create(['title' => 'Databases course']);
        $this->student = User::factory()->create(['name' => 'Ali Raza']);
        CourseEnrollment::factory()->for($this->course)->for($this->student)->approved()->create();
    }

    public function test_an_activity_type_can_be_counted_in_the_sessional_from_the_form(): void
    {
        $url = route('instructor.courses.activities.store', $this->course);
        $this->actingAs($this->instructor)->get(route('instructor.courses.activities.create', $this->course))->assertOk()->assertSee('set the marks scheme on the');

        $quizzes = CourseAssessment::factory()->for($this->course)->create(['name' => 'Quizzes', 'weight' => 25, 'activity_type' => 'Quiz']);
        $elsewhere = CourseAssessment::factory()->create();
        $this->get(route('instructor.courses.activities.create', $this->course))->assertOk()->assertSee('Counts in the sessional as')->assertSee('100% of the sessional, 25 marks');

        // A new part for labs starts at 0%.
        $this->post($url, $this->input(['activity_type' => 'Lab', 'count_in' => 'new']))->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'Lab activities now count in “Labs”; set its percentage'));
        $labs = $this->course->assessments()->where('name', 'Labs')->sole();
        $this->assertSame(['Lab', '0.00'], [$labs->activity_type, $labs->weight]);

        // Counted already: nothing changes, whatever was chosen.
        $this->post($url, $this->input(['activity_type' => 'lab', 'count_in' => 'new']))->assertSessionHasNoErrors();
        $this->assertSame(2, $this->course->assessments()->count());

        // Into an existing part.
        $this->post($url, $this->input(['activity_type' => 'Viva', 'count_in' => (string) $quizzes->id]))->assertSessionHasNoErrors();
        $this->assertSame(['quiz, viva', 'quiz', 'viva'], $quizzes->fresh()->activityTypes());

        $this->post($url, $this->input(['activity_type' => 'Project', 'count_in' => (string) $elsewhere->id]))->assertSessionHasErrors('count_in');
        $this->post($url, $this->input(['activity_type' => 'Project']))->assertSessionHasNoErrors();
        $this->assertSame(2, $this->course->assessments()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return array_merge([
            'activity_type' => 'Assignment', 'title' => 'Design a library database', 'instructions' => 'Draw the tables.',
            'total_marks' => '20', 'requires_submission' => '1', 'is_published' => '1',
        ], $overrides);
    }

    private function activity(array $attributes = []): CourseActivity
    {
        return CourseActivity::factory()->for($this->course)->create(array_merge(['title' => 'Library database', 'total_marks' => 20, 'due_at' => now()->addWeek()], $attributes));
    }

    public function test_publishing_an_activity_tells_the_students_but_hidden_ones_wait(): void
    {
        $this->actingAs($this->instructor)->get(route('instructor.courses.activities.create', $this->course))->assertOk()->assertSee('Viva');

        $this->actingAs($this->instructor)->post(route('instructor.courses.activities.store', $this->course), $this->input([
            'is_published' => '0', 'due_at' => '2027-02-01T23:59', 'timezone' => 'Asia/Karachi',
        ]))->assertRedirect(route('instructor.courses.activities.index', $this->course));

        $activity = CourseActivity::sole();
        $this->assertSame('2027-02-01 18:59:00', $activity->due_at->toDateTimeString());
        $this->assertSame(0, $this->student->notifications()->count());

        $this->actingAs($this->instructor)->put(route('instructor.courses.activities.update', [$this->course, $activity]), $this->input(['due_at' => '2027-02-01T23:59', 'timezone' => 'Asia/Karachi']));

        $notification = $this->student->notifications()->sole();
        $this->assertSame(NotificationKind::ActivityPublished->value, $notification->data['kind']);
        $this->assertSame('New Assignment in “Databases course”: Design a library database', $notification->data['message']);
        $this->assertSame('Due 1 Feb 2027', $notification->data['excerpt']);
    }

    public function test_attachments_are_private_and_sections_and_posts_must_belong_to_the_course(): void
    {
        $otherSection = CourseSection::factory()->create();

        $this->actingAs($this->instructor)->post(route('instructor.courses.activities.store', $this->course), $this->input(['course_section_id' => $otherSection->id]))
            ->assertSessionHasErrors(['course_section_id' => "Choose one of this course's sections."]);

        $this->actingAs($this->instructor)->post(route('instructor.courses.activities.store', $this->course), $this->input([
            'attachment' => UploadedFile::fake()->create('worksheet.pdf', 50, 'application/pdf'),
        ]))->assertSessionHasNoErrors();

        $activity = CourseActivity::sole();
        $this->assertSame('worksheet.pdf', $activity->attachment_name);
        Storage::disk('local')->assertExists($activity->attachment_path);

        $this->actingAs($this->student)->get(route('classroom.activities.attachment', [$this->course, $activity]))->assertOk()->assertDownload('worksheet.pdf');
        $this->actingAs(User::factory()->create())->get(route('classroom.activities.attachment', [$this->course, $activity]))->assertNotFound();
    }

    public function test_other_members_cannot_set_or_grade_activities(): void
    {
        $outsider = User::factory()->create();
        $activity = $this->activity();

        $this->actingAs($outsider)->get(route('instructor.courses.activities.index', $this->course))->assertForbidden();
        $this->actingAs($outsider)->post(route('instructor.courses.activities.store', $this->course), $this->input())->assertForbidden();
        $this->actingAs($this->student)->post(route('instructor.courses.activities.grade', [$this->course, $activity, $this->student]), ['action' => 'grade', 'obtained_marks' => 20])->assertForbidden();
    }

    public function test_students_hand_in_text_and_a_file_and_can_change_it_until_graded(): void
    {
        $activity = $this->activity();

        $this->actingAs($this->student)->get(route('classroom.activities.show', [$this->course, $activity]))->assertOk()->assertSee('Hand in');

        $this->actingAs($this->student)->post(route('classroom.activities.submit', [$this->course, $activity]), [])
            ->assertSessionHasErrors(['submission_text' => 'Write your answer or attach a file.']);

        $this->actingAs($this->student)->post(route('classroom.activities.submit', [$this->course, $activity]), [
            'submission_text' => 'Books, members, loans.', 'file' => UploadedFile::fake()->create('erd.pdf', 80, 'application/pdf'),
        ])->assertSessionHas('success', 'Handed in. You can change it until it is graded.');

        $submission = ActivitySubmission::sole();
        $this->assertSame(SubmissionStatus::Submitted, $submission->status);
        Storage::disk('local')->assertExists($submission->file_path);
        $this->assertSame('Ali Raza handed in “Library database”', $this->instructor->notifications()->sole()->data['message']);

        $firstFile = $submission->file_path;
        $this->actingAs($this->student)->post(route('classroom.activities.submit', [$this->course, $activity]), [
            'submission_text' => 'Books, members, loans, fines.', 'file' => UploadedFile::fake()->create('erd-v2.pdf', 80, 'application/pdf'),
        ])->assertSessionHas('success', 'Your work was updated.');
        Storage::disk('local')->assertMissing($firstFile);
        $this->assertSame(1, $this->instructor->notifications()->count());

        $submission->refresh()->forceFill(['status' => SubmissionStatus::Graded, 'obtained_marks' => 18])->save();
        $this->actingAs($this->student)->post(route('classroom.activities.submit', [$this->course, $activity]), ['submission_text' => 'Too late to change'])->assertForbidden();
    }

    public function test_late_work_is_marked_late_or_refused(): void
    {
        $lateAllowed = $this->activity(['due_at' => now()->subDay(), 'allow_late' => true]);
        $closed = $this->activity(['title' => 'Closed one', 'due_at' => now()->subDay(), 'allow_late' => false]);

        $this->actingAs($this->student)->post(route('classroom.activities.submit', [$this->course, $lateAllowed]), ['submission_text' => 'Sorry, late.'])
            ->assertSessionHas('success', 'Handed in late. Your instructor can see when it arrived.');
        $this->assertSame(SubmissionStatus::Late, ActivitySubmission::sole()->status);

        $this->actingAs($this->student)->post(route('classroom.activities.submit', [$this->course, $closed]), ['submission_text' => 'Late'])->assertForbidden();
        $this->actingAs($this->student)->get(route('classroom.activities.show', [$this->course, $closed]))->assertSee("late work isn't accepted", false);
    }

    public function test_hidden_activities_and_outsiders_are_kept_out(): void
    {
        $hidden = $this->activity(['is_published' => false]);
        $published = $this->activity(['title' => 'Visible activity']);

        $this->actingAs($this->student)->get(route('classroom.activities.show', [$this->course, $hidden]))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('classroom.activities.show', [$this->course, $published]))->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('classroom.activities.submit', [$this->course, $published]), ['submission_text' => 'x'])->assertForbidden();

        $this->actingAs($this->student)->get(route('classroom.show', $this->course))
            ->assertSee('Visible activity')->assertDontSee('Library database');
    }

    public function test_grading_records_marks_and_feedback_and_tells_the_student(): void
    {
        $activity = $this->activity();
        ActivitySubmission::factory()->for($activity, 'activity')->for($this->student)->create();

        $this->actingAs($this->instructor)->get(route('instructor.courses.activities.submissions', [$this->course, $activity]))
            ->assertOk()->assertSee('Ali Raza')->assertSee('Save grade');

        $this->actingAs($this->instructor)->post(route('instructor.courses.activities.grade', [$this->course, $activity, $this->student]), ['action' => 'grade', 'obtained_marks' => 25])
            ->assertSessionHasErrorsIn('grade', ['obtained_marks' => 'The marks can be at most 20.']);

        $this->actingAs($this->instructor)->post(route('instructor.courses.activities.grade', [$this->course, $activity, $this->student]), [
            'action' => 'grade', 'obtained_marks' => '17.5', 'feedback' => 'Good keys; add indexes.',
        ])->assertSessionHasNoErrors();

        $submission = ActivitySubmission::sole();
        $this->assertSame(SubmissionStatus::Graded, $submission->status);
        $this->assertSame('17.50', $submission->obtained_marks);
        $this->assertTrue($submission->gradedBy->is($this->instructor));
        $notification = $this->student->notifications()->sole();
        $this->assertSame('“Library database” was graded: 17.5 / 20', $notification->data['message']);
        $this->assertSame('Good keys; add indexes.', $notification->data['excerpt']);

        $this->actingAs($this->student)->get(route('classroom.activities.show', [$this->course, $activity]))
            ->assertSee('17.5 / 20')->assertSee('Good keys; add indexes.');
    }

    public function test_asking_to_redo_needs_feedback_and_lets_the_student_hand_in_again(): void
    {
        $activity = $this->activity();
        ActivitySubmission::factory()->for($activity, 'activity')->for($this->student)->create();

        $this->actingAs($this->instructor)->post(route('instructor.courses.activities.grade', [$this->course, $activity, $this->student]), ['action' => 'resubmit'])
            ->assertSessionHasErrorsIn('grade', ['feedback' => 'Tell the student what to change.']);
        $this->actingAs($this->instructor)->post(route('instructor.courses.activities.grade', [$this->course, $activity, $this->student]), ['action' => 'resubmit', 'feedback' => 'Add the loans table.']);

        $this->assertSame(SubmissionStatus::Resubmit, ActivitySubmission::sole()->status);
        $this->assertSame('Please redo “Library database” in “Databases course”', $this->student->notifications()->sole()->data['message']);

        $this->actingAs($this->student)->post(route('classroom.activities.submit', [$this->course, $activity]), ['submission_text' => 'Added loans.'])->assertSessionHasNoErrors();
        $this->assertSame(SubmissionStatus::Submitted, ActivitySubmission::sole()->status);
    }

    public function test_activities_without_online_hand_in_can_still_be_marked(): void
    {
        $viva = $this->activity(['activity_type' => 'Viva', 'title' => 'Oral exam', 'requires_submission' => false, 'total_marks' => 10]);

        $this->actingAs($this->instructor)->post(route('instructor.courses.activities.grade', [$this->course, $viva, $this->student]), ['action' => 'resubmit', 'feedback' => 'No'])->assertStatus(409);
        $this->actingAs($this->instructor)->post(route('instructor.courses.activities.grade', [$this->course, $viva, $this->student]), ['action' => 'grade', 'obtained_marks' => 9]);

        $this->assertSame('9.00', ActivitySubmission::sole()->obtained_marks);
        $this->actingAs($this->instructor)->post(route('instructor.courses.activities.grade', [$this->course, $viva, User::factory()->create()]), ['action' => 'grade', 'obtained_marks' => 9])->assertNotFound();
    }

    public function test_the_gradebook_adds_up_graded_work(): void
    {
        $first = $this->activity(['title' => 'First task', 'total_marks' => 20]);
        $second = $this->activity(['title' => 'Second task', 'total_marks' => 30]);
        ActivitySubmission::factory()->for($first, 'activity')->for($this->student)->graded(15)->create();
        ActivitySubmission::factory()->for($second, 'activity')->for($this->student)->create();

        $this->actingAs($this->instructor)->get(route('instructor.courses.gradebook', $this->course))
            ->assertOk()
            ->assertSeeInOrder(['First task', 'Second task', 'Total', 'Ali Raza', '15', 'to grade', '15', '(30%)']);
    }

    public function test_handed_in_files_are_for_the_student_and_the_instructor_only(): void
    {
        $activity = $this->activity();
        Storage::disk('local')->put('courses/1/submissions/answer.pdf', 'PDF');
        $submission = ActivitySubmission::factory()->for($activity, 'activity')->for($this->student)->create(['file_path' => 'courses/1/submissions/answer.pdf', 'original_name' => 'answer.pdf']);
        $url = route('classroom.activities.submission-file', [$this->course, $activity, $submission]);

        $this->actingAs($this->student)->get($url)->assertOk()->assertDownload('answer.pdf');
        $this->actingAs($this->instructor)->get($url)->assertOk();
        $other = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($other)->approved()->create();
        $this->actingAs($other)->get($url)->assertNotFound();
    }

    public function test_deleting_an_activity_removes_its_files_and_my_learning_lists_what_is_due(): void
    {
        $activity = $this->activity(['title' => 'Due next week', 'due_at' => now()->addWeek()]);

        $this->actingAs($this->student)->get(route('learning.index'))->assertSeeInOrder(['Due soon', 'Due next week']);

        Storage::disk('local')->put('courses/1/submissions/a.pdf', 'PDF');
        ActivitySubmission::factory()->for($activity, 'activity')->for($this->student)->create(['file_path' => 'courses/1/submissions/a.pdf']);
        $this->actingAs($this->student)->get(route('learning.index'))->assertDontSee('Due soon');

        $this->actingAs($this->instructor)->delete(route('instructor.courses.activities.destroy', [$this->course, $activity]));
        $this->assertModelMissing($activity);
        Storage::disk('local')->assertMissing('courses/1/submissions/a.pdf');
    }
}
