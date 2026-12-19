<?php

namespace Tests\Feature\Courses;

use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseExamMark;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseResultsTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $fatima;

    private User $saad;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->enrolling()->create(['title' => 'Cloud Computing', 'code' => 'EI-339', 'class_section' => 'Morning']);
        $this->fatima = User::factory()->create();
        $this->saad = User::factory()->create();

        foreach ([[$this->fatima, 'BITF23M001', 'FATIMA MUSHARAF'], [$this->saad, 'BITF23M003', 'SAAD ZUBAIR'], [null, 'BITF23M007', 'ALI HAMZA']] as [$user, $roll, $name]) {
            if ($user !== null) {
                CourseEnrollment::factory()->for($this->course)->for($user)->approved()->create();
            }

            CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => $roll, 'name' => $name, 'user_id' => $user?->id]);
        }

        // Two assignments already due (10 and 50 marks) and a lab not due yet.
        $first = CourseActivity::factory()->for($this->course)->create(['activity_type' => 'Assignment', 'total_marks' => 10, 'due_at' => now()->subWeeks(2)]);
        $second = CourseActivity::factory()->for($this->course)->create(['activity_type' => 'assignment ', 'total_marks' => 50, 'due_at' => now()->subWeek()]);
        $lab = CourseActivity::factory()->for($this->course)->create(['activity_type' => 'Lab', 'total_marks' => 20, 'due_at' => now()->addWeek()]);

        ActivitySubmission::factory()->for($first, 'activity')->for($this->fatima)->graded(8)->create();
        ActivitySubmission::factory()->for($second, 'activity')->for($this->fatima)->graded(25)->create();
        ActivitySubmission::factory()->for($lab, 'activity')->for($this->fatima)->graded(15)->create();
        ActivitySubmission::factory()->for($first, 'activity')->for($this->saad)->create();
    }

    public function test_the_university_scheme_and_the_result_sheet(): void
    {
        $instructor = $this->course->instructor;

        $this->actingAs($instructor)->get(route('instructor.courses.results', $this->course))->assertOk()->assertSee('Use the university scheme');
        $this->actingAs($instructor)->post(route('instructor.courses.results.university-scheme', $this->course))->assertSessionHasNoErrors();

        $parts = $this->course->assessments()->get();
        $this->assertSame(['Assignments', 'Labs', 'Midterm', 'Final'], $parts->pluck('name')->all());
        $this->assertSame(['12.50', '12.50', '35.00', '40.00'], $parts->pluck('weight')->all());
        $midterm = $parts->firstWhere('name', 'Midterm');

        // The midterm paper is out of 50.
        $this->actingAs($instructor)->put(route('instructor.courses.results.update', [$this->course, $midterm]), ['name' => 'Midterm', 'weight' => 35, 'out_of' => 50])
            ->assertSessionHasNoErrors();
        $this->actingAs($instructor)->get(route('instructor.courses.results.exam', [$this->course, $midterm]))->assertOk()->assertSee('Marks / 50');

        $entries = $this->course->rosterEntries()->get()->keyBy('roll_number');
        $this->actingAs($instructor)->put(route('instructor.courses.results.exam.record', [$this->course, $midterm]), ['marks' => [
            $entries['BITF23M001']->id => '40', $entries['BITF23M003']->id => '55',
        ]])->assertSessionHasErrors('marks.'.$entries['BITF23M003']->id);
        $this->actingAs($instructor)->put(route('instructor.courses.results.exam.record', [$this->course, $midterm]), ['marks' => [
            $entries['BITF23M001']->id => '40', $entries['BITF23M003']->id => '25', $entries['BITF23M007']->id => '',
        ]])->assertSessionHas('success', 'Midterm marks saved for 2 students.');

        // Fatima: assignments (0.8 + 0.5) / 2 of 12.5 = 8.13; lab graded early 15/20 of 12.5 = 9.38; midterm 40/50 of 35 = 28.
        // Saad: one assignment handed in but not graded (pending), the other due with nothing = 0; midterm 17.5.
        // Ali hasn't joined: both assignments count as 0.
        $csv = $this->csvLines();
        $this->assertContains('Sr No|Roll No|Name|Assignments (12.5)|Labs (12.5)|Midterm (35)|Final (40)|Sessional (25)|Total (100)', $csv);
        $this->assertContains('1|BITF23M001|FATIMA MUSHARAF|8.13|9.38|28||17.51|45.51', $csv);
        $this->assertContains('2|BITF23M003|SAAD ZUBAIR|0||17.5||0|17.5', $csv);
        $this->assertContains('3|BITF23M007|ALI HAMZA|0||||0|0', $csv);

        $this->actingAs($instructor)->get(route('instructor.courses.results', $this->course))
            ->assertSee('Total weight 100 / 100')->assertSee('1 to grade', false);

        // Best of the assignments only, then counted by marks.
        $assignments = $parts->firstWhere('name', 'Assignments');
        $this->actingAs($instructor)->put(route('instructor.courses.results.update', [$this->course, $assignments]), [
            'name' => 'Assignments', 'weight' => 12.5, 'activity_type' => 'Assignment', 'drop_lowest' => 1,
        ]);
        $this->assertContains('1|BITF23M001|FATIMA MUSHARAF|10|9.38|28||19.38|47.38', $this->csvLines());
        $this->actingAs($instructor)->put(route('instructor.courses.results.update', [$this->course, $assignments]), [
            'name' => 'Assignments', 'weight' => 12.5, 'activity_type' => 'Assignment', 'weigh_by_marks' => '1',
        ]);
        $this->assertContains('1|BITF23M001|FATIMA MUSHARAF|6.88|9.38|28||16.26|44.26', $this->csvLines());
    }

    public function test_the_scheme_adds_up_to_at_most_100(): void
    {
        $instructor = $this->course->instructor;
        CourseAssessment::factory()->for($this->course)->exam('Final', 40, 100)->create();
        CourseAssessment::factory()->for($this->course)->exam('Midterm', 35, 50)->create();

        $this->actingAs($instructor)->post(route('instructor.courses.results.store', $this->course), [
            'kind' => 'activities', 'name' => 'Quizzes', 'weight' => 30, 'activity_type' => 'Quiz',
        ])->assertSessionHasErrorsIn('assessment', ['weight']);
        $this->actingAs($instructor)->post(route('instructor.courses.results.store', $this->course), ['kind' => 'exam', 'name' => 'Viva', 'weight' => 5])
            ->assertSessionHasErrorsIn('assessment', ['out_of']);
        $this->actingAs($instructor)->post(route('instructor.courses.results.store', $this->course), [
            'kind' => 'activities', 'name' => 'Quizzes', 'weight' => 25, 'activity_type' => 'Quiz', 'drop_lowest' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame(['Final', 'Midterm', 'Quizzes'], $this->course->assessments()->pluck('name')->all());
        $this->actingAs($instructor)->post(route('instructor.courses.results.university-scheme', $this->course))->assertStatus(409);
        $this->actingAs(User::factory()->create())->get(route('instructor.courses.results', $this->course))->assertForbidden();
    }

    public function test_students_see_their_marks_once_shown(): void
    {
        $midterm = CourseAssessment::factory()->for($this->course)->exam('Midterm', 35, 50)->create();
        CourseAssessment::factory()->for($this->course)->create(['name' => 'Assignments', 'weight' => 15]);
        CourseExamMark::factory()->for($midterm, 'assessment')->create([
            'course_roster_entry_id' => $this->course->rosterEntries()->where('user_id', $this->fatima->id)->value('id'), 'obtained' => 40,
        ]);

        $this->actingAs($this->fatima)->get(route('classroom.schedule', $this->course))->assertOk()->assertDontSee('Your marks');

        $this->actingAs($this->course->instructor)->put(route('instructor.courses.results.visibility', $this->course), ['results_visible' => '1']);

        $this->actingAs($this->fatima)->get(route('classroom.schedule', $this->course))
            ->assertSee('Your marks')->assertSee('37.75 / 50')->assertSee('40 / 50')->assertSee('9.75 / 15');
    }

    /**
     * @return list<string>
     */
    private function csvLines(): array
    {
        $response = $this->actingAs($this->course->instructor)->get(route('instructor.courses.results.export', $this->course));
        $response->assertOk()->assertDownload('ei-339-cloud-computing-morning-result.csv');

        return array_map(
            fn (string $line): string => implode('|', str_getcsv($line, ',', '"', '')),
            array_values(array_filter(explode("\n", str_replace("\xEF\xBB\xBF", '', $response->streamedContent())))),
        );
    }
}
