<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\AssessmentKind;
use App\Enums\Course\SubmissionStatus;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseExamMark;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use App\Support\XlsxFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UniversityCmsSheetTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private CourseRosterEntry $fatima;

    private CourseRosterEntry $saad;

    /** @var array<string, CourseAssessment> */
    private array $parts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->enrolling()->create();
        $this->fatima = CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BITF23M001', 'name' => 'FATIMA MUSHARAF']);
        $this->saad = CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BITF23M003', 'name' => 'SAAD ZUBAIR']);
        CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BITF23M010', 'dropped_on' => '2026-10-01']);

        $midterm = $this->part('Midterm', AssessmentKind::Exam, 35, ['out_of' => 50, 'breakdown' => [['name' => 'CLO 1', 'out_of' => 30], ['name' => 'CLO 2', 'out_of' => 10], ['name' => 'CLO 3', 'out_of' => 10]]]);
        $this->part('Final', AssessmentKind::Exam, 40, ['out_of' => 120]);
        $this->part('Quizzes', AssessmentKind::Activities, 15, ['activity_type' => 'Quiz', 'count_best' => 5]);
        $this->part('Assignments', AssessmentKind::Activities, 3.75, ['activity_type' => 'Assignment']);
        $this->part('Labs', AssessmentKind::Activities, 6.25, ['activity_type' => 'Lab']);

        $this->examMark($midterm, $this->fatima, 47, ['CLO 1' => 28.5, 'CLO 2' => 9, 'CLO 3' => 9.5]);
        $this->examMark($midterm, $this->saad, 0, null, true);

        foreach ([[10, 8.5, null], [20, 18, 15], [25, 21.5, null], [20, 20, 5], [20, 18, 14], [15, 13, 6], [20, 15, null]] as $index => [$total, $fatima, $saad]) {
            $this->activity('Quiz', 'Quiz '.($index + 1), $total, $fatima, $saad);
        }

        $this->activity('Assignment', 'Assignment 1', 100, 90, 98.5);

        foreach ([[10, 10], [10, 9], [8, null], [10, null]] as $index => [$fatima, $saad]) {
            $this->activity('Lab', 'Lab '.($index + 1), 10, $fatima, $saad);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function part(string $name, AssessmentKind $kind, float $weight, array $attributes): CourseAssessment
    {
        $part = CourseAssessment::factory()->for($this->course)->make();
        $part->forceFill(['name' => $name, 'kind' => $kind, 'weight' => $weight, 'activity_type' => null, 'count_best' => null, 'weigh_by_marks' => false, 'sort_order' => count($this->parts) + 1, ...$attributes])->save();

        return $this->parts[$name] = $part;
    }

    /**
     * @param  array<string, float>|null  $breakdown
     */
    private function examMark(CourseAssessment $exam, CourseRosterEntry $entry, float $obtained, ?array $breakdown = null, bool $isAbsent = false): void
    {
        (new CourseExamMark)->forceFill(['course_assessment_id' => $exam->id, 'course_roster_entry_id' => $entry->id, 'obtained' => $obtained, 'breakdown' => $breakdown, 'is_absent' => $isAbsent])->save();
    }

    /**
     * Marks for Fatima and Saad; null is an absence.
     */
    private function activity(string $type, string $title, float $total, ?float $fatima, ?float $saad): CourseActivity
    {
        $activity = CourseActivity::factory()->for($this->course)->create(['activity_type' => $type, 'title' => $title, 'total_marks' => $total, 'is_published' => true, 'due_at' => null, 'sort_order' => $this->course->activities()->count() + 1]);

        foreach ([[$this->fatima, $fatima], [$this->saad, $saad]] as [$entry, $marks]) {
            (new ActivitySubmission)->forceFill([
                'course_activity_id' => $activity->id, 'course_roster_entry_id' => $entry->id, 'obtained_marks' => $marks ?? 0,
                'is_absent' => $marks === null, 'status' => SubmissionStatus::Graded, 'graded_at' => now(),
            ])->save();
        }

        return $activity;
    }

    /**
     * @param  array<string, mixed>  $choices
     */
    private function download(string $format = 'csv', array $choices = []): string
    {
        return $this->actingAs($this->course->instructor)->get(route('instructor.courses.results.cms.download', [$this->course, $format] + $choices))->assertOk()->getContent();
    }

    public function test_the_file_has_the_columns_of_the_university_cms(): void
    {
        $this->assertSame(implode("\n", [
            '"Roll No.",Name,"Midterm CLO 1(30)","Midterm CLO 2(10)","Midterm CLO 3(10)","Quiz 1(20)","Quiz 2(20)","Quiz 3(20)","Quiz 4(20)","Quiz 5(20)","Assignment 1(100)","Lab 1(10)"',
            // Fatima's best 5 leave out quizzes 1 (8.5 / 10) and 7 (15 / 20).
            'BITF23M001,"FATIMA MUSHARAF",28.5,9,9.5,18,17.2,20,18,17.33,90,9.5',
            // Saad missed quizzes 1, 3 and 7: one of them is among the best 5.
            'BITF23M003,"SAAD ZUBAIR",0,0,0,0,15,5,14,8,98.5,4.75',
        ])."\n", $this->download());
    }

    public function test_the_cms_works_out_the_same_sessional_marks(): void
    {
        $rows = array_map(fn (string $line): array => str_getcsv($line, ',', '"', ''), array_slice(explode("\n", trim($this->download())), 1));
        $page = $this->actingAs($this->course->instructor)->get(route('instructor.courses.results.cms', $this->course))->assertOk()->viewData('sheet');

        foreach ($rows as $index => $row) {
            $sessional = array_sum(array_slice($row, 5, 5)) / 100 * 15 + $row[10] / 100 * 3.75 + $row[11] / 10 * 6.25;
            $this->assertEqualsWithDelta($page['rows'][$index]['sessional'], $sessional, 0.02);
        }
    }

    public function test_the_excel_file_has_the_same_cells(): void
    {
        $rows = array_map(fn (string $line): array => str_getcsv($line, ',', '"', ''), explode("\n", trim($this->download())));
        $path = (string) tempnam(sys_get_temp_dir(), 'cms');
        file_put_contents($path, $this->download('xlsx'));

        $this->assertSame($rows, XlsxFile::sheets($path)[0]);
        unlink($path);
    }

    public function test_the_page_shows_the_sheet_and_how_to_set_up_the_cms(): void
    {
        $this->actingAs($this->course->instructor)->get(route('instructor.courses.results', $this->course))->assertSee(route('instructor.courses.results.cms', $this->course));
        $this->actingAs($this->course->instructor)->get(route('instructor.courses.results.cms', $this->course))->assertOk()
            ->assertSee('Quiz 5(20)')->assertDontSee('Final(120)')->assertDontSee('BITF23M010')->assertDontSee('data-cms-missing', false)
            ->assertSee('5 &times; total 20, normalized 3 each = 15', false)->assertSee('1 &times; total 10, normalized 6.25 = 6.25', false)
            ->assertSee('title="Quiz 3: 21.5 / 25"', false);
    }

    public function test_a_part_can_have_one_column_per_item_and_another_total(): void
    {
        $choices = ['layout' => [$this->parts['Labs']->id => 'separate', $this->parts['Quizzes']->id => 'together'], 'out_of' => [$this->parts['Labs']->id => 20, $this->parts['Quizzes']->id => 15, $this->parts['Assignments']->id => 'x']];
        [$headings, $fatima] = explode("\n", $this->download(choices: $choices));

        $this->assertStringEndsWith('"Quiz 1(15)","Assignment 1(100)","Lab 1(20)","Lab 2(20)","Lab 3(20)","Lab 4(20)"', $headings);
        $this->assertStringEndsWith(',13.58,90,20,20,16,20', $fatima);
    }

    public function test_items_counted_by_marks_with_different_totals_stay_together(): void
    {
        $this->parts['Quizzes']->forceFill(['weigh_by_marks' => true])->save();

        $this->assertStringNotContainsString('Quiz 2', $this->download(choices: ['layout' => [$this->parts['Quizzes']->id => 'separate']]));
    }

    public function test_a_final_with_marks_is_added_and_missing_marks_are_empty(): void
    {
        $this->examMark($this->parts['Final'], $this->fatima, 101.5);
        [$headings, $fatima, $saad] = explode("\n", $this->download());

        $this->assertStringContainsString('"Midterm CLO 3(10)",Final(120),"Quiz 1(20)"', $headings);
        $this->assertStringContainsString(',9.5,101.5,18,', $fatima);
        $this->assertStringContainsString(',0,0,0,,0,15,', $saad);
        $this->actingAs($this->course->instructor)->get(route('instructor.courses.results.cms', $this->course))->assertSee('1 mark is missing');
    }

    public function test_students_of_another_batch_can_be_left_out(): void
    {
        CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BSEF22M014']);
        $page = fn (array $choices) => $this->actingAs($this->course->instructor)->get(route('instructor.courses.results.cms', [$this->course] + $choices))->assertOk();

        $page([])->assertSee('data-cms-row="BSEF22M014"', false);
        $page(['leave_out' => ['BSEF22M']])->assertDontSee('data-cms-row="BSEF22M014"', false)->assertSee('data-cms-row="BITF23M001"', false)->assertSee('leave_out%5B0%5D=BSEF22M', false);
        $page(['leave_out' => ['BSEF22M', 'BITF23M']])->assertSee('Every student is left out');
        $this->assertStringNotContainsString('BSEF22M014', $this->download(choices: ['leave_out' => ['BSEF22M']]));
    }

    public function test_only_the_instructor_sees_it(): void
    {
        $this->actingAs(User::factory()->create())->get(route('instructor.courses.results.cms', $this->course))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('instructor.courses.results.cms.download', [$this->course, 'csv']))->assertForbidden();
    }

    public function test_a_course_without_marks_explains_what_is_needed(): void
    {
        $course = Course::factory()->enrolling()->create();

        $this->actingAs($course->instructor)->get(route('instructor.courses.results.cms', $course))->assertOk()->assertSee('marks scheme');
    }
}
