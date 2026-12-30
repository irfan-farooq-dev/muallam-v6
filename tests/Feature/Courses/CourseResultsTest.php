<?php

namespace Tests\Feature\Courses;

use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseExamMark;
use App\Models\Course\CourseQuiz;
use App\Models\Course\CourseRosterEntry;
use App\Models\Course\QuizAttempt;
use App\Models\Course\QuizQuestion;
use App\Models\User;
use App\Services\Course\CourseResults;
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
            'name' => 'Assignments', 'weight' => 12.5, 'activity_type' => 'Assignment', 'count_best' => 1,
        ]);
        $this->assertContains('1|BITF23M001|FATIMA MUSHARAF|10|9.38|28||19.38|47.38', $this->csvLines());
        $this->actingAs($instructor)->put(route('instructor.courses.results.update', [$this->course, $assignments]), [
            'name' => 'Assignments', 'weight' => 12.5, 'activity_type' => 'Assignment', 'weigh_by_marks' => '1',
        ]);
        $this->assertContains('1|BITF23M001|FATIMA MUSHARAF|6.88|9.38|28||16.26|44.26', $this->csvLines());
    }

    public function test_the_sessional_is_shared_by_percentages(): void
    {
        $instructor = $this->course->instructor;
        $add = fn (string $name, string $type) => $this->actingAs($instructor)->post(route('instructor.courses.results.store', $this->course), ['kind' => 'activities', 'name' => $name, 'activity_type' => $type])->assertSessionHasNoErrors();
        CourseAssessment::factory()->for($this->course)->exam('Final', 40, 120)->create();

        // The first part gets the whole sessional; later ones wait for their percentage.
        $add('Labs', 'Lab');
        $add('Assignments', 'Assignment');
        $add('Quizzes', 'Quiz');
        $this->assertSame(['Labs' => '25.00', 'Assignments' => '0.00', 'Quizzes' => '0.00'], $this->sessionalWeights());

        [$labs, $assignments, $quizzes] = $this->course->assessments()->where('kind', 'activities')->pluck('id')->all();
        $share = fn (float $total, array $percent) => $this->put(route('instructor.courses.results.sessional', $this->course), ['total' => $total, 'percent' => $percent]);

        $share(25, [$labs => 25, $assignments => 25, $quizzes => 50])->assertSessionHasNoErrors();
        $this->assertSame(['Labs' => '6.25', 'Assignments' => '6.25', 'Quizzes' => '12.50'], $this->sessionalWeights());

        $share(25, [$labs => 35, $assignments => 15, $quizzes => 50])->assertSessionHasNoErrors();
        $this->assertSame(['Labs' => '8.75', 'Assignments' => '3.75', 'Quizzes' => '12.50'], $this->sessionalWeights());
        $this->get(route('instructor.courses.results', $this->course))->assertOk()->assertSee('Sessional shares')->assertSee('35%');

        $share(25, [$labs => 35, $assignments => 25, $quizzes => 50])->assertSessionHasErrorsIn('sessional', ['percent']);
        $share(25, [$labs => 50, $assignments => 50])->assertSessionHasErrorsIn('sessional', ['percent.'.$quizzes]);
        $share(61, [$labs => 25, $assignments => 25, $quizzes => 50])->assertSessionHasErrorsIn('sessional', ['total']);
        $this->assertSame(['Labs' => '8.75', 'Assignments' => '3.75', 'Quizzes' => '12.50'], $this->sessionalWeights());

        // Rounded thirds still add up to the total.
        $share(25, [$labs => 33.33, $assignments => 33.33, $quizzes => 33.34])->assertSessionHasNoErrors();
        $this->assertSame(['Labs' => '8.33', 'Assignments' => '8.33', 'Quizzes' => '8.34'], $this->sessionalWeights());

        // Removing a part leaves the sessional total to the others.
        $share(25, [$labs => 25, $assignments => 25, $quizzes => 50]);
        $this->delete(route('instructor.courses.results.destroy', [$this->course, $assignments]))->assertSessionHasNoErrors();
        $this->assertSame(['Labs' => '8.33', 'Quizzes' => '16.67'], $this->sessionalWeights());

        $this->actingAs(User::factory()->create());
        $share(25, [$labs => 50, $quizzes => 50])->assertForbidden();
    }

    /**
     * @return array<string, string>
     */
    public function test_a_part_counts_its_type_written_as_one_or_many(): void
    {
        $part = ['kind' => 'activities', 'name' => 'Labs', 'activity_type' => 'Labs'];
        $this->actingAs($this->course->instructor)->post(route('instructor.courses.results.store', $this->course), $part)->assertSessionHasNoErrors();
        $labs = $this->course->assessments()->sole();
        $this->assertSame([$labs->id => 1], app(CourseResults::class)->itemCounts($this->course, $this->course->assessments()->get()));

        // The same type can't be counted twice; assignments with marks are reported as not counted.
        $this->post(route('instructor.courses.results.store', $this->course), [...$part, 'name' => 'Lab work', 'activity_type' => 'Lab'])
            ->assertSessionHasErrorsIn('assessment', ['activity_type']);
        $this->get(route('instructor.courses.results', $this->course))->assertOk()->assertSee('data-uncounted', false)->assertSee('no part counts the type “Assignment”')->assertDontSee('no part counts the type “Lab”');

        app(CourseResults::class)->showToStudents($this->course);
        $lab = $this->course->activities()->where('activity_type', 'Lab')->sole();
        $this->actingAs($this->fatima)->get(route('classroom.marks', $this->course))->assertOk()->assertSee('data-my-mark="'.$lab->title.'"', false)->assertSee('15 / 20');
    }

    private function sessionalWeights(): array
    {
        return $this->course->assessments()->where('kind', 'activities')->pluck('weight', 'name')->map(fn ($weight): string => number_format((float) $weight, 2))->all();
    }

    public function test_an_activity_counts_in_one_part_when_two_parts_name_its_type(): void
    {
        $course = Course::factory()->enrolling()->create(['results_visible' => true]);
        $entry = CourseRosterEntry::factory()->for($course)->create(['user_id' => $this->fatima->id]);
        CourseEnrollment::factory()->for($course)->for($this->fatima)->approved()->create();
        // Listed first, but the part for assignments alone is the one that gets them.
        $labs = CourseAssessment::factory()->for($course)->create(['name' => 'Labs', 'weight' => 6.25, 'activity_type' => 'Lab, Assignments', 'sort_order' => 1]);
        $assignments = CourseAssessment::factory()->for($course)->create(['name' => 'Assignments', 'weight' => 3.75, 'activity_type' => 'Assignment', 'sort_order' => 2]);

        foreach (['Lab 1' => [7, 10], 'Lab 2' => [10, 10], 'Lab 3' => [8, 10], 'Lab 4' => [0, 10], 'Assignment 1' => [97.5, 100]] as $title => [$marks, $total]) {
            $activity = CourseActivity::factory()->for($course)->create(['title' => $title, 'activity_type' => str($title)->before(' ')->toString(), 'total_marks' => $total, 'due_at' => now()->subWeek()]);
            ActivitySubmission::factory()->for($activity, 'activity')->for($this->fatima)->graded($marks)->create();
        }

        $results = app(CourseResults::class);
        $row = $results->forEntry($course, $entry)['row'];

        $this->assertSame(['Lab 1', 'Lab 2', 'Lab 3', 'Lab 4'], array_column($row['parts'][$labs->id]['items'], 'title'));
        $this->assertSame(['Assignment 1'], array_column($row['parts'][$assignments->id]['items'], 'title'));
        $this->assertSame([3.91, 3.66, 7.57], [$row['parts'][$labs->id]['score'], $row['parts'][$assignments->id]['score'], $row['sessional']]);
        $this->assertSame([$labs->id => 4, $assignments->id => 1], $results->itemCounts($course, $course->assessments()->orderBy('sort_order')->get()));
        $this->actingAs($this->fatima)->get(route('classroom.activities.show', [$course, $activity]))->assertOk()->assertSeeInOrder(['Counts in', 'Assignments']);
    }

    public function test_an_exam_paper_is_scaled_and_its_date_can_be_added_later(): void
    {
        $exam = ['kind' => 'exam', 'name' => 'Final', 'weight' => 40, 'out_of' => 120];
        $this->actingAs($this->course->instructor)->post(route('instructor.courses.results.store', $this->course), $exam)->assertSessionHasNoErrors();
        $final = $this->course->assessments()->sole();
        $this->assertNull($final->held_on);

        $this->put(route('instructor.courses.results.update', [$this->course, $final]), [...$exam, 'held_on' => '2027-01-14'])->assertSessionHasNoErrors();
        $this->assertSame('marks out of 120, scaled to 40 · held on 14 Jan 2027', $final->fresh()->ruleLabel());

        $entry = $this->course->rosterEntries()->where('roll_number', 'BITF23M001')->sole();
        $this->put(route('instructor.courses.results.exam.record', [$this->course, $final]), ['marks' => [$entry->id => '90']])->assertSessionHasNoErrors();
        $this->assertContains('1|BITF23M001|FATIMA MUSHARAF|30|30', $this->csvLines());
    }

    public function test_the_scheme_adds_up_to_at_most_100(): void
    {
        $instructor = $this->course->instructor;
        CourseAssessment::factory()->for($this->course)->exam('Final', 40, 100)->create();
        CourseAssessment::factory()->for($this->course)->exam('Midterm', 35, 50)->create();

        $this->actingAs($instructor)->post(route('instructor.courses.results.store', $this->course), [
            'kind' => 'exam', 'name' => 'Viva', 'weight' => 30, 'out_of' => 10,
        ])->assertSessionHasErrorsIn('assessment', ['weight']);
        $this->actingAs($instructor)->post(route('instructor.courses.results.store', $this->course), ['kind' => 'exam', 'name' => 'Viva', 'weight' => 5])
            ->assertSessionHasErrorsIn('assessment', ['out_of']);
        $this->actingAs($instructor)->post(route('instructor.courses.results.store', $this->course), [
            'kind' => 'activities', 'name' => 'Quizzes', 'weight' => 25, 'activity_type' => 'Quiz', 'count_best' => 5,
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

        $this->actingAs($this->fatima)->get(route('classroom.marks', $this->course))->assertOk()->assertSee('shown the marks yet')->assertDontSee('data-my-result', false);

        $this->actingAs($this->course->instructor)->put(route('instructor.courses.results.visibility', $this->course), ['results_visible' => '1']);

        $this->actingAs($this->fatima)->get(route('classroom.marks', $this->course))
            ->assertOk()->assertSee('Your marks')->assertSee('37.75 / 50')->assertSee('40 / 50')->assertSee('9.75 / 15');
    }

    public function test_online_quizzes_count_the_best_attempt_and_missed_ones_as_zero(): void
    {
        $instructor = $this->course->instructor;
        $first = CourseQuiz::factory()->for($this->course)->create();
        QuizQuestion::factory()->for($first, 'quiz')->count(2)->create(['points' => 5]);
        $second = CourseQuiz::factory()->for($this->course)->create();
        QuizQuestion::factory()->for($second, 'quiz')->create(['points' => 4]);
        CourseQuiz::factory()->for($this->course)->create(['is_published' => false]);
        $fatimaEnrollment = $this->course->enrollments()->where('user_id', $this->fatima->id)->sole();
        $saadEnrollment = $this->course->enrollments()->where('user_id', $this->saad->id)->sole();

        // Fatima: first quiz 4/10 then 8/10 (best counts), second 4/4. Saad: first 5/10, second not taken; an unfinished attempt doesn't count.
        QuizAttempt::factory()->for($first, 'quiz')->for($fatimaEnrollment, 'enrollment')->create(['score' => 4, 'max_score' => 10, 'submitted_at' => now()]);
        QuizAttempt::factory()->for($first, 'quiz')->for($fatimaEnrollment, 'enrollment')->create(['score' => 8, 'max_score' => 10, 'submitted_at' => now()]);
        QuizAttempt::factory()->for($second, 'quiz')->for($fatimaEnrollment, 'enrollment')->create(['score' => 4, 'max_score' => 4, 'submitted_at' => now()]);
        QuizAttempt::factory()->for($first, 'quiz')->for($saadEnrollment, 'enrollment')->create(['score' => 5, 'max_score' => 10, 'submitted_at' => now()]);
        QuizAttempt::factory()->for($second, 'quiz')->for($saadEnrollment, 'enrollment')->create(['score' => 4, 'max_score' => 4]);

        // The university scheme adds them as one more sessional category: Assignments, Labs, Online quizzes share 25.
        $this->actingAs($instructor)->post(route('instructor.courses.results.university-scheme', $this->course));
        $this->assertSame(['Assignments:8.33', 'Labs:8.33', 'Online quizzes:8.34', 'Midterm:35.00', 'Final:40.00'],
            $this->course->assessments()->get()->map(fn (CourseAssessment $part): string => $part->name.':'.$part->weight)->all());

        // Each quiz equally: Fatima (0.8 + 1) / 2, Saad (0.5 + 0) / 2, Ali never joined: 0.
        $quizzes = $this->course->assessments()->where('name', 'Online quizzes')->sole();
        $this->assertContains('Sr No|Roll No|Name|Assignments (8.33)|Labs (8.33)|Online quizzes (8.34)|Midterm (35)|Final (40)|Sessional (25)|Total (100)', $this->csvLines());
        $this->assertContains('1|BITF23M001|FATIMA MUSHARAF|5.41|6.25|7.51|||19.17|19.17', $this->csvLines());
        $this->assertContains('2|BITF23M003|SAAD ZUBAIR|0||2.09|||2.09|2.09', $this->csvLines());
        $this->assertContains('3|BITF23M007|ALI HAMZA|0||0|||0|0', $this->csvLines());

        // By marks: Saad 5 of 14.
        $this->actingAs($instructor)->put(route('instructor.courses.results.update', [$this->course, $quizzes]), ['name' => 'Online quizzes', 'weight' => 8.34, 'weigh_by_marks' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertContains('2|BITF23M003|SAAD ZUBAIR|0||2.98|||2.98|2.98', $this->csvLines());
        $this->actingAs($instructor)->get(route('instructor.courses.results', $this->course))->assertSee('online quizzes (best attempt)')->assertSee('1 not taken');

        // Added by hand, it needs no activity type.
        $quizzes->delete();
        $this->actingAs($instructor)->post(route('instructor.courses.results.store', $this->course), ['kind' => 'quizzes', 'name' => 'Quizzes', 'weight' => 5])
            ->assertSessionHasNoErrors();
        $this->assertNull($this->course->assessments()->where('name', 'Quizzes')->sole()->activity_type);
    }

    public function test_marks_can_be_hidden_from_students_again(): void
    {
        $midterm = CourseAssessment::factory()->for($this->course)->exam('Midterm', 35, 50)->create();
        CourseAssessment::factory()->for($this->course)->create(['name' => 'Assignments', 'weight' => 15]);
        CourseExamMark::factory()->for($midterm, 'assessment')->create(['course_roster_entry_id' => $this->course->rosterEntries()->where('user_id', $this->fatima->id)->value('id'), 'obtained' => 40]);
        $show = fn (string $visible) => $this->actingAs($this->course->instructor)->put(route('instructor.courses.results.visibility', $this->course), ['results_visible' => $visible, 'from' => 'activities']);

        $show('1');
        $this->get(route('instructor.courses.activities.index', $this->course))->assertOk()->assertSee('Hide from students');
        $this->get(route('instructor.courses.results', $this->course))->assertOk()->assertSee('Hide from students');
        $this->actingAs($this->fatima)->get(route('classroom.show', $this->course))->assertOk()->assertSee('8/10')->assertSee('data-classroom-page="marks"', false);

        $show('0')->assertRedirect(route('instructor.courses.activities.index', $this->course));
        $this->get(route('instructor.courses.activities.index', $this->course))->assertOk()->assertSee('Show to students')->assertDontSee('Hide from students');
        $this->actingAs($this->fatima)->get(route('classroom.show', $this->course))->assertOk()->assertDontSee('8/10')->assertDontSee('data-classroom-page="marks"', false);
        $this->get(route('classroom.marks', $this->course))->assertOk()->assertDontSee('data-my-result', false);

        $show('1');
        $this->actingAs($this->fatima)->get(route('classroom.marks', $this->course))->assertOk()->assertSee('40 / 50');
        $this->actingAs($this->course->instructor)->get(route('classroom.marks', $this->course))->assertRedirect(route('instructor.courses.results', $this->course));
    }

    public function test_the_best_items_to_count_are_set_with_the_sessional_shares(): void
    {
        $part = CourseAssessment::factory()->for($this->course)->create(['name' => 'Assignments', 'weight' => 25]);
        $share = fn (?string $best) => $this->actingAs($this->course->instructor)
            ->put(route('instructor.courses.results.sessional', $this->course), ['total' => 25, 'percent' => [$part->id => 100], 'best' => [$part->id => $best]]);

        $this->actingAs($this->course->instructor)->get(route('instructor.courses.results', $this->course))->assertOk()->assertSeeInOrder(['Count the best', 'of 2']);
        // Fatima has 8 / 10 and 25 / 50.
        $share('1')->assertSessionHasNoErrors();
        $this->assertSame(1, $part->fresh()->count_best);
        $this->assertContains('1|BITF23M001|FATIMA MUSHARAF|20|20|20', $this->csvLines());

        $share('')->assertSessionHasNoErrors();
        $this->assertNull($part->fresh()->count_best);
        $share('0')->assertSessionHasErrorsIn('sessional', ['best.'.$part->id]);
    }

    public function test_dropped_students_are_read_only_and_keep_their_marks(): void
    {
        $midterm = CourseAssessment::factory()->for($this->course)->exam('Midterm', 35, 50)->create();
        $entries = $this->course->rosterEntries()->get()->keyBy('roll_number');
        $dropped = $entries['BITF23M003'];
        CourseExamMark::factory()->for($midterm, 'assessment')->create(['course_roster_entry_id' => $dropped->id, 'obtained' => 21]);
        $dropped->forceFill(['dropped_on' => now()])->save();
        $this->actingAs($this->course->instructor);

        // Their disabled boxes are not sent: the mark stays, and can't be changed.
        $record = fn (array $marks) => $this->put(route('instructor.courses.results.exam.record', [$this->course, $midterm]), ['marks' => $marks])->assertSessionHasNoErrors();
        $record([$entries['BITF23M001']->id => '40']);
        $record([$entries['BITF23M001']->id => '40', $dropped->id => '50']);
        $this->assertSame('21.00', $midterm->examMarks()->where('course_roster_entry_id', $dropped->id)->sole()->obtained);

        $lab = CourseActivity::where('activity_type', 'Lab')->sole();
        $this->put(route('instructor.courses.activities.marks.update', [$this->course, $lab]), ['marks' => [$dropped->id => '9']]);
        $this->assertFalse($lab->submissions()->where('course_roster_entry_id', $dropped->id)->exists());

        foreach ([route('instructor.courses.results.exam', [$this->course, $midterm]), route('instructor.courses.activities.marks', [$this->course, $lab])] as $url) {
            $this->get($url)->assertOk()->assertSee('row-dropped', false)->assertSee('disabled', false);
        }
        foreach (['results', 'attendance', 'roster', 'gradebook'] as $page) {
            $this->get(route('instructor.courses.'.$page, $this->course))->assertOk()->assertSee('badge-dropped', false);
        }
        $this->get(route('instructor.courses.results.student', [$this->course, $dropped]))->assertOk()->assertSee('read-only')->assertDontSee('Email to student');
        $this->post(route('instructor.courses.results.student.email', [$this->course, $dropped]))->assertStatus(409);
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
