<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\AssessmentKind;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseExamMark;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use App\Services\Course\CourseResults;
use App\Support\CsvFile;
use App\Support\XlsxFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class MarksImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADINGS = 'Roll No.,Name,Midterm CLO 1(30),Midterm CLO 2(10),Quiz 1 (T.M: 10) - Date: 17-09-2026,Quiz 2 (T.M: 20) - Date: 29-09-2026 ,,Midterm Q1,Lab 1 (T.M: 10) - Date: 24-09-2026,';

    private Course $course;

    private User $instructor;

    private User $fatima;

    /** @var array<string, CourseRosterEntry> */
    private array $rows = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-26 10:00');

        $this->course = Course::factory()->enrolling()->create(['title' => 'Cloud Computing', 'code' => 'EI-339', 'class_section' => 'Morning']);
        $this->instructor = $this->course->instructor;
        $this->fatima = User::factory()->create(['email' => 'bitf23m001@pucit.edu.pk']);
        CourseEnrollment::factory()->for($this->course)->for($this->fatima)->approved()->create();

        foreach (['BITF23M001' => 'FATIMA MUSHARAF', 'BITF23M003' => 'SAAD ZUBAIR', 'BITF23M007' => 'ALI HAMZA', 'BITF23M010' => 'FABIHA KHAN', 'BITF23M011' => 'AYESHA TANVEER'] as $roll => $name) {
            $this->rows[$roll] = CourseRosterEntry::factory()->for($this->course)->create([
                'roll_number' => $roll, 'name' => $name,
                'user_id' => $roll === 'BITF23M001' ? $this->fatima->id : null,
                'dropped_on' => $roll === 'BITF23M010' ? '2026-10-01' : null,
            ]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  list<string>  $lines
     * @param  array<string, string>  $options
     */
    private function upload(array $lines, string $headings = self::HEADINGS, array $options = ['create_missing' => '1', 'empty_is_absent' => '1']): TestResponse
    {
        return $this->actingAs($this->instructor)->post(route('instructor.courses.activities.import-marks.read', $this->course), $options + [
            'file' => UploadedFile::fake()->createWithContent('Marks Sheet.csv', implode("\n", [$headings, ...$lines])),
        ]);
    }

    private function preview(): TestResponse
    {
        return $this->actingAs($this->instructor)->get(route('instructor.courses.activities.import-marks', $this->course));
    }

    /**
     * @param  list<string>  $addStudents
     */
    private function save(array $addStudents = []): TestResponse
    {
        return $this->actingAs($this->instructor)->put(route('instructor.courses.activities.import-marks.save', $this->course), ['add_students' => $addStudents]);
    }

    private function show(): void
    {
        $this->actingAs($this->instructor)->put(route('instructor.courses.results.visibility', $this->course), ['results_visible' => '1', 'from' => 'activities'])
            ->assertRedirect(route('instructor.courses.activities.index', $this->course));
    }

    private function mark(string $activity, string $roll): ?ActivitySubmission
    {
        return CourseActivity::where('title', $activity)->sole()->submissions()->where('course_roster_entry_id', $this->rows[$roll]->id)->first();
    }

    /**
     * @return list<string>
     */
    private function sampleLines(): array
    {
        return [
            'BITF23M001,FATIMA MUSHARAF,28.5,9,8.5,18,,9,9,',
            'bitf23m003,SAAD ZUBAIR,27.5,8,Absent,15,,10,SSI Visit,',
            'BITF23M007,ALI HAMZA,25,10,8.5,,,9,25,',
            'BITF23M010,FABIHA KHAN,0,0,,,,,,',
            'BITF23M099,NOT LISTED,20,5,5,5,,5,5,',
        ];
    }

    public function test_the_sheet_is_checked_before_anything_is_saved(): void
    {
        CourseClassSession::factory()->for($this->course)->create(['held_on' => '2026-09-17', 'starts_at' => '12:15', 'ends_at' => '14:15']);

        $this->upload($this->sampleLines())->assertRedirect(route('instructor.courses.activities.import-marks', $this->course));

        $this->preview()->assertOk()
            ->assertSee('3</strong> students matched', false)
            ->assertSee('Thu 17 Sep 2026')->assertSee('Class 12:15')
            ->assertSee('No class on the schedule that day')
            ->assertSeeInOrder(['Empty cells that will count as absent', 'Quiz 2', 'BITF23M007'])
            ->assertSee('“SSI Visit”: BITF23M003 (Lab 1)')
            ->assertSee('BITF23M007, Lab 1: “25” is not a mark from 0 to 10')
            ->assertSee('BITF23M099')
            ->assertSee('Dropped students, skipped: BITF23M010')
            ->assertSee('nothing changes: BITF23M011')
            ->assertSee('Midterm Q1')
            ->assertSee('A marks scheme will be added')
            ->assertSee('CLO 1 (30) + CLO 2 (10)');

        $this->assertSame([0, 0, 0], [CourseActivity::count(), CourseExamMark::count(), CourseAssessment::count()]);
    }

    public function test_saving_adds_the_activities_with_dates_absences_and_the_exam_per_clo(): void
    {
        $class = CourseClassSession::factory()->for($this->course)->create(['held_on' => '2026-09-17']);
        $this->upload($this->sampleLines());

        $this->save()->assertSessionHas('success', '11 marks saved. New activities: Quiz 1, Quiz 2, Lab 1.');

        $quiz = CourseActivity::where('title', 'Quiz 1')->sole();
        $this->assertSame(['Quiz', '10.00', false, true, true], [$quiz->activity_type, $quiz->total_marks, $quiz->requires_submission, $quiz->is_published, $quiz->marks_hidden]);
        $this->assertSame([$class->id, '2026-09-17'], [$quiz->course_class_session_id, $quiz->due_at->toDateString()]);
        $this->assertSame('Lab', CourseActivity::where('title', 'Lab 1')->value('activity_type'));

        $this->assertSame(['8.50', false, $this->fatima->id], [$this->mark('Quiz 1', 'BITF23M001')->obtained_marks, $this->mark('Quiz 1', 'BITF23M001')->is_absent, $this->mark('Quiz 1', 'BITF23M001')->user_id]);

        foreach ([['Quiz 1', 'BITF23M003'], ['Quiz 2', 'BITF23M007'], ['Lab 1', 'BITF23M003']] as [$title, $roll]) {
            $this->assertSame(['0.00', true], [$this->mark($title, $roll)->obtained_marks, $this->mark($title, $roll)->is_absent], "{$title} {$roll}");
        }

        // An unreadable mark, a dropped student and one missing from the sheet get nothing.
        $this->assertNull($this->mark('Lab 1', 'BITF23M007'));
        $this->assertNull($this->mark('Quiz 1', 'BITF23M010'));
        $this->assertNull($this->mark('Quiz 1', 'BITF23M011'));

        $this->assertSame(['Quizzes:12.50:5', 'Labs:6.25:', 'Assignments:6.25:', 'Midterm:35.00:', 'Final:40.00:'],
            $this->course->assessments()->get()->map(fn (CourseAssessment $part): string => "{$part->name}:{$part->weight}:{$part->count_best}")->all());
        $midterm = $this->course->assessments()->where('name', 'Midterm')->sole();
        $this->assertSame(['40.00', 3], [$midterm->out_of, $midterm->examMarks()->count()]);
        $fatimas = $midterm->examMarks()->where('course_roster_entry_id', $this->rows['BITF23M001']->id)->sole();
        $this->assertSame('37.50', $fatimas->obtained);
        $this->assertEquals(['CLO 1' => 28.5, 'CLO 2' => 9], $fatimas->breakdown);

        $this->assertSame(0, $this->fatima->notifications()->count());
        $this->save()->assertStatus(410);
    }

    public function test_a_corrected_sheet_updates_only_what_changed(): void
    {
        $this->upload($this->sampleLines());
        $this->save(['BITF23M099']);
        $this->show();

        // The same sheet again: nothing to do.
        $this->upload($this->sampleLines());
        $this->preview()->assertSee('0 new, 0 changed');
        $this->save()->assertSessionHas('success', 'No marks changed.');

        $this->upload([
            'BITF23M001,FATIMA MUSHARAF,29.5,8,9,,,9,9,',
            'BITF23M003,SAAD ZUBAIR,27.5,8,7,15,,10,8,',
        ]);
        $this->preview()
            ->assertSee('BITF23M001, Quiz 1: 8.5 → 9')
            ->assertSee('BITF23M003, Quiz 1: Absent → 7')
            ->assertSee('BITF23M001, Midterm: 37.5 → 37.5 (marks per CLO)');
        $this->save()->assertSessionHas('success', '4 marks saved.');

        $this->assertSame(['7.00', false], [$this->mark('Quiz 1', 'BITF23M003')->obtained_marks, $this->mark('Quiz 1', 'BITF23M003')->is_absent]);
        // An emptied cell doesn't take a saved mark away.
        $this->assertSame('18.00', $this->mark('Quiz 2', 'BITF23M001')->obtained_marks);
        $this->assertSame(3, CourseActivity::count());
        $this->assertFalse(CourseActivity::where('marks_hidden', true)->exists(), 'Corrections to marks students see stay shown.');
    }

    public function test_students_see_their_marks_only_once_shown(): void
    {
        $lines = ['BITF23M001,FATIMA,8,18,Absent,5,10,9,7'];
        $headings = 'Roll No.,Name,Quiz 1 (10),Quiz 2 (20),Quiz 3 (10),Quiz 4 (10),Quiz 5 (10),Quiz 6 (10),Midterm (T.M: 10)';
        $this->upload($lines, $headings);
        $this->save();
        $quiz = CourseActivity::where('title', 'Quiz 1')->sole();

        $this->actingAs($this->instructor)->get(route('instructor.courses.activities.index', $this->course))->assertSee('data-hidden-marks', false)->assertSee('Marks not shown');
        $this->actingAs($this->fatima)->get(route('classroom.activities.show', [$this->course, $quiz]))->assertOk()->assertDontSee('data-grade', false)
            ->assertSee('data-marks-hidden', false)->assertDontSee('data-counts-in', false);
        $this->actingAs($this->fatima)->get(route('classroom.show', $this->course))->assertOk()->assertDontSee('8/10')->assertDontSee('data-my-marks-link', false);

        // A result already shown leaves hidden marks out.
        $this->course->forceFill(['results_visible' => true])->save();
        $this->actingAs($this->fatima)->get(route('classroom.marks', $this->course))->assertOk()->assertSee('Your marks')->assertDontSee('Quiz 1')->assertDontSee('7 / 10');

        $this->show();

        $this->actingAs($this->fatima)->get(route('classroom.activities.show', [$this->course, $quiz]))->assertOk()->assertSee('8 / 10')->assertSee('80%')
            ->assertSeeInOrder(['Total marks', 'Teacher', $this->instructor->name, 'Counts in', 'Quizzes', 'best 5', 'Counted'])->assertDontSee('data-marks-hidden', false);
        $this->actingAs($this->fatima)->get(route('classroom.show', $this->course))->assertOk()->assertSee('8/10')->assertSee('Absent')->assertSee('data-my-marks-link', false);
        // Best 5 of 6: (0.8 + 0.9 + 0.5 + 1 + 0.9) / 5 of 12.5; the missed one isn't counted.
        $this->actingAs($this->fatima)->get(route('classroom.marks', $this->course))->assertOk()
            ->assertSee('10.25 / 12.5')->assertSee('24.5 / 35')
            ->assertSeeInOrder(['Quiz 3', 'Not counted', 'Absent', 'Quiz 4'])
            ->assertSee('Your best 5 count.');
    }

    public function test_labs_and_assignments_count_together(): void
    {
        $part = CourseAssessment::factory()->for($this->course)->create(['name' => 'Labs and assignments', 'weight' => 12.5, 'activity_type' => 'Lab, Assignment']);
        $this->upload(['BITF23M001,FATIMA,8,10,5'], 'Roll No.,Name,Lab 1 (T.M: 10) - Date: 24-09-2026,Lab 2 (20),Assignment 1 (T.M: 10) - 01-10-2026');
        $this->save();

        $sheet = app(CourseResults::class)->sheet($this->course);
        $row = collect($sheet['rows'])->first(fn (array $row): bool => $row['entry']->is($this->rows['BITF23M001']));
        $this->assertSame(7.5, $row['parts'][$part->id]['score'], '(0.8 + 0.5 + 0.5) / 3 of 12.5');
        $this->assertSame(['Lab 1', 'Lab 2', 'Assignment 1'], array_column($row['parts'][$part->id]['items'], 'title'));
        $this->assertSame('2026-10-01', CourseActivity::where('title', 'Assignment 1')->sole()->due_at->toDateString());

        // A type counts in one part only.
        $this->actingAs($this->instructor)->post(route('instructor.courses.results.store', $this->course), ['kind' => 'activities', 'name' => 'Labs', 'weight' => 5, 'activity_type' => 'lab'])
            ->assertSessionHasErrorsIn('assessment', ['activity_type']);
    }

    public function test_columns_that_can_not_be_used_are_explained(): void
    {
        CourseAssessment::factory()->for($this->course)->create();
        $activity = CourseActivity::factory()->for($this->course)->create(['title' => 'Quiz 1', 'activity_type' => 'Quiz', 'total_marks' => 20]);

        $this->upload(
            ['BITF23M001,8,5,,30,4,12', 'BITF23M003,,5,,30,4,'],
            'Roll No.,Quiz 1 (10),Viva,Lab 4 (T.M: 10) - Date: 30-12-2026,Final (40),Project (5) - 31-02-2026,Quiz 9 (T.M: 20) - Date: 31-12-2026',
        );
        $this->preview()
            ->assertSee('was 20')
            ->assertSee('no activity is called “Viva”')
            ->assertSee('Lab 4: no marks in it yet.')
            ->assertSee('your marks scheme has no Final exam')
            ->assertSee('“31-02-2026” is not a date');
        $this->save();

        $this->assertSame('10.00', $activity->fresh()->total_marks);
        $this->assertNull($this->mark('Quiz 9', 'BITF23M003'), 'An empty cell before the date is not an absence.');
        $this->assertSame(0, $this->course->assessments()->where('kind', AssessmentKind::Exam)->count());

        $this->upload(['8'], 'Quiz 1 (10)')->assertSessionHasErrorsIn('marksImport', ['file']);
        $this->upload(['BITF23M001,8'], 'Roll No.,Viva')->assertSessionHasErrorsIn('marksImport', ['file']);
        $this->upload(['BITF23M001,8'], 'Roll No.,Viva (10)', ['empty_is_absent' => '1'])->assertSessionHasErrorsIn('marksImport', ['file']);
    }

    public function test_work_waiting_to_be_graded_is_not_marked_absent(): void
    {
        $lab = CourseActivity::factory()->for($this->course)->create(['title' => 'Lab 1', 'activity_type' => 'Lab', 'total_marks' => 10, 'requires_submission' => true, 'due_at' => '2026-12-01 18:00']);
        ActivitySubmission::factory()->for($lab, 'activity')->for($this->fatima)->create();

        $this->upload(['BITF23M001,', 'BITF23M003,6'], 'Roll No.,Lab 1 (T.M: 10) - Date: 24-09-2026');
        $this->save()->assertSessionHas('success', '1 mark saved.');

        $this->assertNull($this->mark('Lab 1', 'BITF23M001')->obtained_marks);
        $this->assertSame('2026-12-01 18:00', $lab->fresh()->due_at->format('Y-m-d H:i'), 'Online hand-in keeps its due time.');
    }

    public function test_absences_and_clo_marks_can_be_corrected_by_hand(): void
    {
        $this->upload($this->sampleLines());
        $this->save();
        $quiz = CourseActivity::where('title', 'Quiz 1')->sole();
        [$fatima, $saad] = [$this->rows['BITF23M001']->id, $this->rows['BITF23M003']->id];

        $this->actingAs($this->instructor)->get(route('instructor.courses.activities.marks', [$this->course, $quiz]))->assertOk()->assertSee('SAAD ZUBAIR was absent');
        $this->actingAs($this->instructor)->put(route('instructor.courses.activities.marks.update', [$this->course, $quiz]), [
            // Saad took it later: the typed mark counts although "Absent" is still ticked.
            'marks' => [$fatima => '', $saad => '6'], 'absent' => [$fatima => '1', $saad => '1'],
        ])->assertSessionHasNoErrors();
        $this->assertSame([true, '0.00'], [$this->mark('Quiz 1', 'BITF23M001')->is_absent, $this->mark('Quiz 1', 'BITF23M001')->obtained_marks]);
        $this->assertSame([false, '6.00'], [$this->mark('Quiz 1', 'BITF23M003')->is_absent, $this->mark('Quiz 1', 'BITF23M003')->obtained_marks]);

        $midterm = $this->course->assessments()->where('name', 'Midterm')->sole();
        $url = route('instructor.courses.results.exam.record', [$this->course, $midterm]);
        $this->actingAs($this->instructor)->get(route('instructor.courses.results.exam', [$this->course, $midterm]))->assertOk()->assertSee('CLO 1 / 30')->assertSee('value="28.5"', false);
        $this->actingAs($this->instructor)->put($url, ['clo' => [$fatima => ['30', '11']]])->assertSessionHasErrors("clo.{$fatima}.1");
        $this->actingAs($this->instructor)->put($url, ['clo' => [$fatima => ['30', '10'], $saad => ['', '']], 'absent' => [$saad => '1']])
            ->assertSessionHas('success', 'Midterm marks saved for 2 students.');
        $this->assertSame('40.00', $midterm->examMarks()->where('course_roster_entry_id', $fatima)->value('obtained'));
        $this->assertTrue($midterm->examMarks()->where('course_roster_entry_id', $saad)->sole()->is_absent);
    }

    public function test_words_in_a_cell_are_kept_as_the_comment_of_the_absence(): void
    {
        $headings = 'Roll No.,Name,Quiz 1 (T.M: 10),Quiz 2 (T.M: 10),Midterm (T.M: 50)';
        $this->upload(['BITF23M001,FATIMA,SSI Visit,Absent (ill),Leave - 2 days', 'BITF23M003,SAAD,Absent,A,40', 'BITF23M007,ALI,l5,7 marks,30'], $headings);
        $this->preview()->assertOk()->assertSee('“SSI Visit”: BITF23M001 (Quiz 1)')->assertSee('“ill”: BITF23M001 (Quiz 2)')
            ->assertSee('BITF23M007, Quiz 1: “l5” is not a mark')->assertSee('“7 marks” is not a mark');
        $this->save();

        $this->assertSame([true, 'SSI Visit', '0.00'], [$this->mark('Quiz 1', 'BITF23M001')->is_absent, $this->mark('Quiz 1', 'BITF23M001')->absence_note, $this->mark('Quiz 1', 'BITF23M001')->obtained_marks]);
        $this->assertSame('ill', $this->mark('Quiz 2', 'BITF23M001')->absence_note);
        $this->assertSame([null, null], [$this->mark('Quiz 1', 'BITF23M003')->absence_note, $this->mark('Quiz 2', 'BITF23M003')->absence_note]);
        $this->assertSame('Leave - 2 days', CourseExamMark::where('course_roster_entry_id', $this->rows['BITF23M001']->id)->sole()->absence_note);

        $this->show();
        $this->actingAs($this->fatima)->get(route('classroom.marks', $this->course))->assertOk()->assertSee('Absent (SSI Visit)')->assertSee('absent: Leave - 2 days');

        // A plain "Absent" keeps the comment, another one replaces it, and a mark removes it.
        $this->upload(['BITF23M001,FATIMA,Absent,Hospital,45'], $headings);
        $this->preview()->assertSee('0 new, 2 changed')->assertSee('Quiz 2: Absent (ill) → Absent (Hospital)')->assertSee('Midterm: Absent (Leave - 2 days) → 45');
        $this->save();
        $this->assertSame(['SSI Visit', 'Hospital'], [$this->mark('Quiz 1', 'BITF23M001')->absence_note, $this->mark('Quiz 2', 'BITF23M001')->absence_note]);
        $this->assertNull(CourseExamMark::where('course_roster_entry_id', $this->rows['BITF23M001']->id)->sole()->absence_note);
    }

    public function test_comments_can_be_edited_by_hand(): void
    {
        $this->upload($this->sampleLines());
        $this->save();
        $quiz = CourseActivity::where('title', 'Quiz 1')->sole();
        [$fatima, $saad] = [$this->rows['BITF23M001']->id, $this->rows['BITF23M003']->id];

        $this->actingAs($this->instructor)->put(route('instructor.courses.activities.marks.update', [$this->course, $quiz]), [
            'marks' => [$fatima => '6', $saad => ''], 'absent' => [$saad => '1'], 'notes' => [$fatima => 'Late', $saad => 'Sick'],
        ])->assertSessionHasNoErrors();
        $this->assertSame([null, 'Sick'], [$this->mark('Quiz 1', 'BITF23M001')->absence_note, $this->mark('Quiz 1', 'BITF23M003')->absence_note]);
        $this->actingAs($this->instructor)->get(route('instructor.courses.activities.marks', [$this->course, $quiz]))->assertOk()->assertSee('value="Sick"', false);

        $midterm = $this->course->assessments()->where('name', 'Midterm')->sole();
        $this->actingAs($this->instructor)->put(route('instructor.courses.results.exam.record', [$this->course, $midterm]), [
            'clo' => [$fatima => ['30', '10']], 'absent' => [$saad => '1'], 'notes' => [$saad => 'Leave'],
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->instructor)->get(route('instructor.courses.results.exam', [$this->course, $midterm]))->assertOk()->assertSee('value="Leave"', false);
    }

    public function test_students_missing_from_the_roster_are_added_with_their_marks(): void
    {
        // Already joined with their university email, but not on the roster.
        $athar = User::factory()->create(['email' => 'bsef22m045@pucit.edu.pk']);
        CourseEnrollment::factory()->for($this->course)->for($athar)->approved()->create();

        $this->upload([...$this->sampleLines(), 'bsef22m045,Athar Ali,27.5,8.5,Absent,14.5,,9,9,', 'BSEF22M014,Ameer Mavia,24.5,6,5,18,,9,9,', 'Average,,25,8,7,15,,9,9,']);
        $this->preview()->assertOk()
            ->assertSeeInOrder(['Students not on the roster (3)', 'BITF23M099', 'BSEF22M045', 'Athar Ali', 'bsef22m045@pucit.edu.pk'])
            ->assertSee('Not a roll number, skipped:')->assertSee('AVERAGE');
        $this->assertSame(5, $this->course->rosterEntries()->count());

        // BITF23M099 is unticked.
        $this->save(['BSEF22M045', 'BSEF22M014'])->assertSessionHas('success', fn (string $message): bool => str_contains($message, '2 students were added to the roster'));

        $this->assertFalse($this->course->rosterEntries()->where('roll_number', 'BITF23M099')->exists());
        $entry = $this->course->rosterEntries()->where('roll_number', 'BSEF22M045')->sole();
        $this->assertSame(['Athar Ali', 'bsef22m045@pucit.edu.pk', $athar->id], [$entry->name, $entry->email, $entry->user_id]);
        $quiz = CourseActivity::where('title', 'Quiz 2')->sole();
        $this->assertSame(['14.50', $athar->id], [$quiz->submissions()->where('course_roster_entry_id', $entry->id)->sole()->obtained_marks, $quiz->submissions()->where('course_roster_entry_id', $entry->id)->sole()->user_id]);
        $this->assertSame('36.00', CourseExamMark::where('course_roster_entry_id', $entry->id)->sole()->obtained);

        // Roll numbers that weren't in the sheet can't be slipped in.
        $this->upload($this->sampleLines());
        $this->save(['HACKER001']);
        $this->assertFalse($this->course->rosterEntries()->where('roll_number', 'HACKER001')->exists());
    }

    public function test_only_the_instructor_can_import(): void
    {
        $this->actingAs($this->fatima)->post(route('instructor.courses.activities.import-marks.read', $this->course))->assertForbidden();
        $this->actingAs($this->fatima)->get(route('instructor.courses.activities.import-marks', $this->course))->assertForbidden();
        $this->actingAs($this->fatima)->put(route('instructor.courses.activities.import-marks.save', $this->course))->assertForbidden();
        $this->preview()->assertRedirect(route('instructor.courses.activities.index', $this->course));
    }

    public function test_the_marks_are_downloaded_in_the_layout_of_the_import(): void
    {
        $this->upload($this->sampleLines());
        $this->save();
        $quiz = CourseActivity::where('title', 'Quiz 1')->sole();
        $quiz->update(['due_at' => '2026-09-17 17:00']);
        $this->mark('Quiz 2', 'BITF23M007')->forceFill(['absence_note' => '2 days ill'])->save();

        $csv = $this->download('csv')->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
        $xlsx = $this->download('xlsx')->getContent();
        $this->actingAs($this->instructor)->get(route('instructor.courses.activities.index', $this->course))->assertSee('data-marks-export', false);
        [$csvPath, $xlsxPath] = [$this->file($csv), $this->file($xlsx)];
        $rows = CsvFile::read($csvPath);

        $this->assertSame(['Roll No.', 'Name', 'Midterm CLO 1 (30)', 'Midterm CLO 2 (10)', 'Final (T.M: 120)', 'Quiz 1 (T.M: 10) - Date: 17-09-2026', 'Quiz 2 (T.M: 20) - Date: 29-09-2026', 'Lab 1 (T.M: 10) - Date: 24-09-2026'], $rows[0]);
        $this->assertSame(['BITF23M003', 'SAAD ZUBAIR', '27.5', '8', '', 'Absent', '15', 'SSI Visit'], $rows[2]);
        $this->assertSame('Absent (2 days ill)', $rows[3][6]);
        $this->assertSame($rows[2], XlsxFile::sheets($xlsxPath)[0][2]);

        // Uploaded again unchanged, nothing changes: marks, comments and the due time stay. (Ayesha has no marks; her
        // empty cells would count as absent.)
        foreach (['Marks.csv' => $csv, 'Marks.xlsx' => $xlsx] as $name => $content) {
            $this->uploadFile($name, $content, emptyIsAbsent: false)->assertRedirect(route('instructor.courses.activities.import-marks', $this->course));
            $this->save()->assertSessionHas('success', fn (string $message): bool => str_starts_with($message, 'No marks changed'));
        }
        $this->assertSame('2026-09-17 17:00', $quiz->fresh()->due_at->format('Y-m-d H:i'));

        $this->actingAs($this->fatima)->get(route('instructor.courses.activities.export-marks', [$this->course, 'csv']))->assertForbidden();
    }

    public function test_an_exam_with_another_name_comes_back_to_the_same_exam(): void
    {
        $exam = $this->course->assessments()->make()->forceFill(['kind' => AssessmentKind::Exam, 'name' => 'Viva exam', 'weight' => 10, 'out_of' => 20]);
        $exam->save();
        CourseExamMark::factory()->for($exam, 'assessment')->for($this->rows['BITF23M001'], 'rosterEntry')->create(['obtained' => 15]);

        $this->uploadFile('Marks.csv', str_replace('FATIMA MUSHARAF",15', 'FATIMA MUSHARAF",16', (string) $this->download('csv')->getContent()));
        $this->save();

        $this->assertSame(16.0, (float) $exam->examMarks()->where('course_roster_entry_id', $this->rows['BITF23M001']->id)->sole()->obtained);
        $this->assertSame(0, $this->course->activities()->count());
    }

    public function test_an_excel_file_is_read_like_a_csv(): void
    {
        // As Excel saves it: shared text, a notes tab first, a formula, a number with rounding noise and an error.
        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
        $zip->addFromString('xl/workbook.xml', "<workbook {$main} xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><sheets><sheet name=\"Notes\" sheetId=\"1\" r:id=\"rId1\"/><sheet name=\"Marks\" sheetId=\"2\" r:id=\"rId2\"/></sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Target="/xl/worksheets/sheet2.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', "<sst {$main}><si><t>Roll No.</t></si><si><r><t>Quiz 1 </t></r><r><t>(T.M: 20)</t></r></si><si><t>BITF23M001</t></si><si><t>BITF23M003</t></si><si><t>BITF23M007</t></si><si><t>SSI Visit</t></si><si><t>BITF23M011</t></si></sst>");
        $zip->addFromString('xl/worksheets/sheet1.xml', "<worksheet {$main}><sheetData><row r=\"1\"><c r=\"A1\"><v>1</v></c></row></sheetData></worksheet>");
        $zip->addFromString('xl/worksheets/sheet2.xml', "<worksheet {$main}><sheetData><row r=\"2\"><c r=\"A2\" t=\"s\"><v>0</v></c><c r=\"C2\" t=\"s\"><v>1</v></c></row>"
            .'<row r="3"><c r="A3" t="s"><v>2</v></c><c r="C3"><f>7+7.75</f><v>14.750000000000002</v></c></row><row r="4"><c r="A4" t="s"><v>3</v></c><c r="C4" t="s"><v>5</v></c></row>'
            .'<row r="5"><c r="A5" t="s"><v>4</v></c><c r="C5" t="e"><v>#N/A</v></c></row><row r="6"><c r="A6" t="s"><v>6</v></c><c r="C6"><f>A1</f></c></row></sheetData></worksheet>');
        $zip->close();

        $this->uploadFile('Marks.xlsx', (string) file_get_contents($path))->assertRedirect(route('instructor.courses.activities.import-marks', $this->course));
        $this->preview()->assertSee('“#N/A” is not a mark', false)->assertSee('“=formula” is not a mark', false);
        $this->save();

        $this->assertSame(14.75, (float) $this->mark('Quiz 1', 'BITF23M001')->obtained_marks);
        $this->assertSame('SSI Visit', $this->mark('Quiz 1', 'BITF23M003')->absence_note);
        $this->assertNull($this->mark('Quiz 1', 'BITF23M007'));
        $this->assertNull($this->mark('Quiz 1', 'BITF23M011'));
        unlink($path);
    }

    public function test_files_that_are_not_a_sheet_are_refused(): void
    {
        $this->uploadFile('Marks.xls', 'old')->assertSessionHasErrorsIn('marksImport', ['file' => 'Upload an Excel (.xlsx) or CSV file. In Excel: File > Save As.']);
        $this->uploadFile('Marks.xlsx', "PK\x03\x04 broken")->assertSessionHasErrorsIn('marksImport', ['file']);
        $this->uploadFile('Marks.xlsx', "\xD0\xCF\x11\xE0 with a password")->assertSessionHasErrorsIn('marksImport', ['file']);
    }

    public function test_a_lab_handed_in_the_day_after_goes_to_the_class_chosen(): void
    {
        $class = CourseClassSession::factory()->for($this->course)->create(['held_on' => '2026-10-15']);
        $other = CourseClassSession::factory()->for($this->course)->create(['held_on' => '2026-10-13']);
        $foreign = CourseClassSession::factory()->create(['held_on' => '2026-10-15']);
        $headings = 'Roll No.,Lab 1 (T.M: 10) - Date: 16-10-2026,Assignment 1 (T.M: 10) - Date: 16-10-2026';
        $save = fn (array $classes): TestResponse => $this->actingAs($this->instructor)->put(route('instructor.courses.activities.import-marks.save', $this->course), ['classes' => $classes]);

        // The class of the day before is suggested; assignments have no class.
        $this->upload(['BITF23M001,9,8'], $headings);
        $page = $this->preview()->assertOk()->assertSee('No class on the schedule that day')->assertSee('value="'.$class->id.'" selected', false)->getContent();
        $this->assertSame(1, substr_count($page, 'data-choose-class'));
        $save([0 => (string) $class->id])->assertSessionHasNoErrors();
        $lab = CourseActivity::where('title', 'Lab 1')->sole();
        $this->assertSame([$class->id, '2026-10-16'], [$lab->course_class_session_id, $lab->due_at->toDateString()]);
        $this->assertNull(CourseActivity::where('title', 'Assignment 1')->sole()->course_class_session_id);

        // Uploading the sheet again keeps the class, also without a choice; another one can be chosen, but not another course's.
        $lab->update(['course_class_session_id' => $other->id]);
        $this->upload(['BITF23M001,9,8'], $headings);
        $this->preview()->assertSee('value="'.$other->id.'" selected', false);
        $save([]);
        $this->assertSame($other->id, $lab->fresh()->course_class_session_id);

        $lab->update(['submission_link' => 'https://forms.gle/abc']);
        $this->upload(['BITF23M001,9,8'], $headings);
        $save([0 => (string) $class->id]);
        $this->assertSame($class->id, $lab->fresh()->course_class_session_id);

        $this->upload(['BITF23M001,9,8'], $headings);
        $save([0 => (string) $foreign->id]);
        $this->assertNull($lab->fresh()->course_class_session_id);
    }

    private function download(string $format): TestResponse
    {
        return $this->actingAs($this->instructor)->get(route('instructor.courses.activities.export-marks', [$this->course, $format]))
            ->assertOk()->assertDownload('ei-339-cloud-computing-morning-marks-sheet.'.$format);
    }

    private function uploadFile(string $name, string $content, bool $emptyIsAbsent = true): TestResponse
    {
        return $this->actingAs($this->instructor)->post(route('instructor.courses.activities.import-marks.read', $this->course), [
            'create_missing' => '1', 'empty_is_absent' => $emptyIsAbsent ? '1' : '0', 'file' => UploadedFile::fake()->createWithContent($name, $content),
        ]);
    }

    private function file(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'marks');
        file_put_contents($path, $content);
        $this->beforeApplicationDestroyed(fn (): bool => @unlink($path));

        return $path;
    }

    public function test_new_and_changed_activities_are_highlighted(): void
    {
        $headings = 'Roll No.,Name,Quiz 1 (10),Quiz 2 (10)';
        $this->upload(['BITF23M001,FATIMA,8,7'], $headings);
        $this->preview()->assertSee('data-import-column="Quiz 1" class="row-added"', false);
        $this->save();
        $index = fn (): TestResponse => $this->actingAs($this->instructor)->get(route('instructor.courses.activities.index', $this->course))->assertOk();
        $this->assertSame(2, substr_count($index()->getContent(), '<tr class="row-added">'));
        // Only right after the import.
        $index()->assertDontSee('row-added', false);

        $this->upload(['BITF23M001,FATIMA,9,7,6'], $headings.',Lab 1 (10)');
        $this->preview()
            ->assertSee('data-import-column="Quiz 1" class="row-changed"', false)
            ->assertSee('data-import-column="Quiz 2" class=""', false)
            ->assertSee('data-import-column="Lab 1" class="row-added"', false)
            ->assertSeeInOrder(['row-changed">BITF23M001, Quiz 1: 8 → 9'], false);
        $this->save();
        $html = $index()->assertSee('New from the sheet')->assertSee('Changed by the sheet')->getContent();
        $this->assertSame([1, 1], [substr_count($html, '<tr class="row-added">'), substr_count($html, '<tr class="row-changed">')]);
    }
}
