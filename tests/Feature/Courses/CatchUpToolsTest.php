<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\AttendanceMark;
use App\Enums\Course\SubmissionStatus;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\ClassAttendance;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseRosterEntry;
use App\Models\Course\CourseTimetableSlot;
use App\Models\User;
use App\Services\Course\AttendanceImport;
use App\Services\Course\CourseResults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CatchUpToolsTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $instructor;

    private User $fatima;

    private CourseRosterEntry $fatimaRow;

    private CourseRosterEntry $aliRow;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-20 10:00');

        $this->course = Course::factory()->enrolling()->create(['title' => 'Cloud Computing', 'join_code' => 'CC2026']);
        $this->instructor = $this->course->instructor;
        $this->fatima = User::factory()->create(['email' => 'bitf23m001@pucit.edu.pk']);
        CourseEnrollment::factory()->for($this->course)->for($this->fatima)->approved()->create();
        $this->fatimaRow = CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BITF23M001', 'name' => 'FATIMA MUSHARAF', 'email' => 'bitf23m001@pucit.edu.pk', 'user_id' => $this->fatima->id]);
        // Ali hasn't signed up.
        $this->aliRow = CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BITF23M007', 'name' => 'ALI HAMZA', 'email' => 'bitf23m007@pucit.edu.pk']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function csv(string $contents): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('sheet.csv', $contents);
    }

    public function test_the_marks_grid_grades_every_roster_student_even_without_an_account(): void
    {
        $lab = CourseActivity::factory()->for($this->course)->create(['activity_type' => 'Lab', 'title' => 'Lab 1', 'total_marks' => 20, 'due_at' => now()->subWeek()]);
        ActivitySubmission::factory()->for($lab, 'activity')->for($this->fatima)->create();

        $this->actingAs($this->instructor)->get(route('instructor.courses.activities.index', $this->course))->assertSee('Import marks from a spreadsheet')->assertSee(route('instructor.courses.activities.marks', [$this->course, $lab]));
        $this->actingAs($this->instructor)->get(route('instructor.courses.activities.marks', [$this->course, $lab]))
            ->assertOk()->assertSee('Marks / 20')->assertSee('Handed in')->assertSee('ALI HAMZA');

        $this->actingAs($this->instructor)->put(route('instructor.courses.activities.marks.update', [$this->course, $lab]), ['marks' => [$this->fatimaRow->id => '21']])
            ->assertSessionHasErrors('marks.'.$this->fatimaRow->id);
        $this->actingAs($this->instructor)->put(route('instructor.courses.activities.marks.update', [$this->course, $lab]), ['marks' => [
            $this->fatimaRow->id => '18', $this->aliRow->id => '12.5',
        ]])->assertSessionHas('success', 'Marks saved for “Lab 1”: 2 students.');

        $fatimaWork = $lab->submissions()->where('user_id', $this->fatima->id)->sole();
        $this->assertSame(['18.00', SubmissionStatus::Graded, $this->fatimaRow->id], [$fatimaWork->obtained_marks, $fatimaWork->status, $fatimaWork->course_roster_entry_id]);
        $aliMarks = $lab->submissions()->where('course_roster_entry_id', $this->aliRow->id)->sole();
        $this->assertNull($aliMarks->user_id);
        $this->assertSame('12.50', $aliMarks->obtained_marks);

        // The results count it: 12.5 of 20 on a 10-weight Labs category.
        CourseAssessment::factory()->for($this->course)->create(['name' => 'Labs', 'weight' => 10, 'activity_type' => 'Lab']);
        $aliResult = collect(app(CourseResults::class)->sheet($this->course)['rows'])->first(fn (array $row): bool => $row['entry']->is($this->aliRow));
        $this->assertSame(6.25, $aliResult['total']);

        // Emptying a box takes the mark away; Fatima's handed-in work stays, waiting to be graded.
        $this->actingAs($this->instructor)->put(route('instructor.courses.activities.marks.update', [$this->course, $lab]), ['marks' => [$this->fatimaRow->id => '']]);
        $this->assertSame([null, SubmissionStatus::Submitted], [$fatimaWork->fresh()->obtained_marks, $fatimaWork->fresh()->status]);

        // Ali signs up with his roster email and joins: the marks are his.
        $ali = User::factory()->create(['email' => 'bitf23m007@pucit.edu.pk']);
        $this->actingAs($ali)->post(route('courses.enroll', $this->course), ['join_code' => 'CC2026'])->assertSessionHasNoErrors();
        $this->assertSame($ali->id, $aliMarks->fresh()->user_id);
        $this->actingAs($ali)->get(route('classroom.activities.show', [$this->course, $lab]))->assertOk()->assertSee('12.5');
    }

    public function test_marks_from_a_gradebook_csv_by_roll_number(): void
    {
        $assignment = CourseActivity::factory()->for($this->course)->create(['activity_type' => 'Assignment', 'title' => 'Assignment 1', 'total_marks' => 20, 'due_at' => now()->subMonth()]);

        $this->actingAs($this->instructor)->post(route('instructor.courses.activities.import-marks', $this->course), [
            'create_missing' => '1',
            'file' => $this->csv(
                "Sr No,Roll No,Name,Quiz 1 (10),Quiz 2 (10),assignment 1,Viva,Total\n"
                ."1,BITF23M001,FATIMA MUSHARAF,8,A,15,5,28\n"
                ."2,bitf23m007,ALI HAMZA,7.5,,25,,7.5\n"
                ."3,BITF23M099,NOT LISTED,5,5,5,,15\n"
            ),
        ])->assertSessionHas('warning', '4 marks imported for Quiz 1, Quiz 2, Assignment 1. New activities: Quiz 1, Quiz 2.')
            ->assertSessionHas('importErrors', [
                'Column “Viva” skipped: no activity is called “Viva” (to create it, add its total, e.g. “Viva (10)”, and tick “Create missing activities”).',
                'Line 3, Assignment 1: “25” is not a mark from 0 to 20.',
                'Line 4: roll number BITF23M099 is not on the roster.',
            ]);

        $quiz = CourseActivity::where('title', 'Quiz 1')->sole();
        $this->assertSame(['Quiz', '10.00', false, true], [$quiz->activity_type, $quiz->total_marks, $quiz->requires_submission, $quiz->is_published]);
        $this->assertTrue($quiz->isPastDue());
        $this->assertSame('7.50', $quiz->submissions()->where('course_roster_entry_id', $this->aliRow->id)->value('obtained_marks'));
        $this->assertSame('0.00', CourseActivity::where('title', 'Quiz 2')->sole()->submissions()->where('user_id', $this->fatima->id)->value('obtained_marks'));
        $this->assertSame('15.00', $assignment->submissions()->where('user_id', $this->fatima->id)->value('obtained_marks'));
        $this->assertSame(0, $this->fatima->notifications()->count(), 'Activities recorded afterwards are added quietly.');
    }

    public function test_activities_can_be_handed_in_through_a_link_and_past_ones_are_quiet(): void
    {
        $input = ['activity_type' => 'Assignment', 'title' => 'Cloud report', 'total_marks' => '10', 'is_published' => '1', 'hand_in' => 'link'];

        $this->actingAs($this->instructor)->post(route('instructor.courses.activities.store', $this->course), $input)->assertSessionHasErrors('submission_link');
        $this->actingAs($this->instructor)->post(route('instructor.courses.activities.store', $this->course), $input + ['submission_link' => 'https://forms.gle/abc123', 'due_at' => '2026-10-01T23:59'])
            ->assertSessionHas('success', '“Cloud report” is added (it was already held or due, so students weren\'t notified).');

        $activity = CourseActivity::sole();
        $this->assertSame(['https://forms.gle/abc123', false], [$activity->submission_link, $activity->requires_submission]);
        $this->assertSame(0, $this->fatima->notifications()->count());

        $this->actingAs($this->fatima)->get(route('classroom.activities.show', [$this->course, $activity]))
            ->assertSee('Open the hand-in form')->assertSee('https://forms.gle/abc123')->assertDontSee('name="submission_text"', false);
    }

    public function test_attendance_is_imported_from_the_university_sheet_after_a_preview(): void
    {
        CourseTimetableSlot::factory()->for($this->course)->create(['weekday' => 2, 'starts_at' => '12:15', 'ends_at' => '14:15', 'room' => 'Room 1']);
        $scheduled = CourseClassSession::factory()->for($this->course)->create(['held_on' => '2026-09-08']);
        CourseClassSession::factory()->for($this->course)->create(['held_on' => '2026-09-10']);
        ClassAttendance::factory()->for($scheduled, 'classSession')->for($this->fatimaRow, 'rosterEntry')->create(['status' => 'absent']);

        $sheet = "Sr. No.,Roll No.,Name,08/09/2026,10/09/2026,15/09/2026,05/01/2027,No. of Presents,Present Percentage (%)\n"
            ."1,BITF23M001,FATIMA MUSHARAF,P,A,L,P,1,33\n"
            ."2,BITF23M007,ALI HAMZA,P,x,NA,,1,100\n"
            ."3,BITF23M099,NOT LISTED,P,P,P,,3,100\n"
            ."4,BITF23M011,USMAN TARIQ,P,NA,N/A,,1,100\n";
        $usman = CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BITF23M011', 'name' => 'USMAN TARIQ']);

        $this->actingAs($this->instructor)->post(route('instructor.courses.attendance.import.read', $this->course), ['file' => $this->csv($sheet)])
            ->assertRedirect(route('instructor.courses.attendance.import', $this->course));

        $this->actingAs($this->instructor)->get(route('instructor.courses.attendance.import', $this->course))
            ->assertOk()
            ->assertSee('3</strong> students matched by roll number', false)
            ->assertSee('BITF23M011 USMAN TARIQ')
            ->assertSee('of which 1 are not on the schedule')
            ->assertSee('Dates still to come are skipped: 5 Jan 2027')
            ->assertSee('Not on the roster, skipped: BITF23M099')
            ->assertSee('BITF23M007 on 10 Sep: “x”', false);
        $this->assertSame(1, ClassAttendance::count(), 'Nothing is saved before confirming.');

        $this->actingAs($this->instructor)->put(route('instructor.courses.attendance.import.save', $this->course))
            ->assertSessionHas('success', 'Attendance imported for 3 classes (4 marks); 1 class added that were not on the schedule; 1 student marked as dropped.');

        // NA on 2 or more dates: dropped from the first NA date, with no marks.
        $this->assertSame(['2026-09-10', AttendanceImport::DROPOUT_REASON], [$usman->fresh()->dropped_on->toDateString(), $usman->fresh()->drop_reason]);

        $marks = ClassAttendance::with('classSession')->get()->mapWithKeys(fn (ClassAttendance $mark): array => [
            $mark->rosterEntry->roll_number.' '.$mark->classSession->held_on->toDateString() => $mark->status,
        ]);
        $this->assertEquals([
            'BITF23M001 2026-09-08' => AttendanceMark::Present,
            'BITF23M001 2026-09-10' => AttendanceMark::Absent,
            'BITF23M001 2026-09-15' => AttendanceMark::Leave,
            'BITF23M007 2026-09-08' => AttendanceMark::Present,
        ], $marks->sortKeys()->all());

        $added = $this->course->classSessions()->whereDate('held_on', '2026-09-15')->sole();
        $this->assertSame(['12:15:00', 'Room 1', true], [$added->starts_at, $added->room, $added->isMakeup()]);
        $this->actingAs($this->instructor)->put(route('instructor.courses.attendance.import.save', $this->course))->assertStatus(410);
    }
}
