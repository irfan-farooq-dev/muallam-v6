<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\QuestionType;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseQuiz;
use App\Models\Course\CourseSection;
use App\Models\Course\QuizAttempt;
use App\Models\Course\QuizQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizzesTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private CourseSection $section;

    private User $student;

    private CourseQuiz $quiz;

    private QuizQuestion $single;

    private QuizQuestion $multiple;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->enrolling()->create(['pass_mark' => 60]);
        $this->section = CourseSection::factory()->for($this->course)->create(['title' => 'Week 1']);
        $this->student = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($this->student)->approved()->create();
        $this->quiz = CourseQuiz::factory()->for($this->course)->create(['course_section_id' => $this->section->id, 'title' => 'Week 1 check']);
        $this->single = QuizQuestion::factory()->for($this->quiz, 'quiz')->withOptions(['Primary key', 'Foreign key', 'Index'], [0])->create(['prompt' => 'What identifies a row?', 'points' => 1, 'sort_order' => 1]);
        $this->multiple = QuizQuestion::factory()->for($this->quiz, 'quiz')->withOptions(['SELECT', 'DROP', 'WHERE'], [0, 2])
            ->create(['type' => QuestionType::Multiple, 'prompt' => 'Which are used to read data?', 'points' => 2, 'sort_order' => 2, 'explanation' => 'DROP deletes a table.']);
    }

    /**
     * @return array<int, list<int>>
     */
    private function answers(bool $singleRight, bool $multipleRight): array
    {
        $singleOptions = $this->single->options()->pluck('id', 'text');
        $multipleOptions = $this->multiple->options()->pluck('id', 'text');

        return [
            $this->single->id => [$singleRight ? $singleOptions['Primary key'] : $singleOptions['Index']],
            $this->multiple->id => $multipleRight ? [$multipleOptions['SELECT'], $multipleOptions['WHERE']] : [$multipleOptions['SELECT']],
        ];
    }

    private function startAttempt(): QuizAttempt
    {
        $this->actingAs($this->student)->post(route('classroom.quizzes.start', [$this->course, $this->quiz]))
            ->assertRedirect(route('classroom.quizzes.show', [$this->course, $this->quiz]));

        return QuizAttempt::whereNull('submitted_at')->latest('id')->firstOrFail();
    }

    public function test_the_instructor_builds_a_quiz_and_publishes_it_once_it_has_questions(): void
    {
        $instructor = $this->course->instructor;

        $this->actingAs($instructor)->post(route('instructor.courses.quizzes.store', $this->course), [
            'title' => 'Final exam', 'course_section_id' => '', 'is_required' => '1', 'time_limit_minutes' => '20', 'max_attempts' => '2',
        ])->assertSessionHasNoErrors();
        $final = CourseQuiz::where('title', 'Final exam')->sole();
        $this->assertTrue($final->isFinal());
        $this->assertFalse($final->is_published);

        $this->actingAs($instructor)->post(route('instructor.courses.quizzes.store', $this->course), ['title' => 'Another final', 'course_section_id' => ''])
            ->assertSessionHasErrors(['placement' => 'The course already has a final quiz. Choose a section for this one.']);

        $this->actingAs($instructor)->put(route('instructor.courses.quizzes.update', [$this->course, $final]), ['title' => 'Final exam', 'is_published' => '1'])
            ->assertSessionHasErrors(['is_published' => 'Add at least one question before publishing the quiz.']);

        $url = route('instructor.courses.quizzes.questions.store', [$this->course, $final]);
        $this->actingAs($instructor)->post($url, ['form' => 'new-question', 'type' => 'single', 'prompt' => 'Two right?', 'options' => [
            ['text' => 'A', 'is_correct' => '1'], ['text' => 'B', 'is_correct' => '1'], ['text' => '', 'is_correct' => '0'],
        ]])->assertSessionHasErrorsIn('question', ['options' => 'Mark exactly one option as the right answer.']);
        $this->actingAs($instructor)->post($url, ['form' => 'new-question', 'type' => 'single', 'prompt' => 'Lonely?', 'options' => [['text' => 'A', 'is_correct' => '1']]])
            ->assertSessionHasErrorsIn('question', ['options' => 'Give at least two answer options.']);

        $this->actingAs($instructor)->post($url, ['form' => 'new-question', 'type' => 'single', 'prompt' => 'Is SQL a language?', 'points' => '2', 'options' => [
            ['text' => 'Yes', 'is_correct' => '1'], ['text' => 'No', 'is_correct' => '0'],
        ]])->assertSessionHasNoErrors();

        $question = $final->questions()->sole();
        $this->assertSame(2, $question->points);
        $this->assertSame(['Yes', 'No'], $question->options->pluck('text')->all());

        // Editing keeps the ids of options that stay.
        $yes = $question->options->firstWhere('text', 'Yes');
        $this->actingAs($instructor)->put(route('instructor.courses.quizzes.questions.update', [$this->course, $final, $question]), [
            'form' => 'question-'.$question->id, 'type' => 'single', 'prompt' => 'Is SQL a language?', 'options' => [
                ['id' => $yes->id, 'text' => 'Yes, it is', 'is_correct' => '1'], ['text' => 'Not at all', 'is_correct' => '0'],
            ],
        ])->assertSessionHasNoErrors();
        $this->assertSame([$yes->id], $question->options()->where('is_correct', true)->pluck('id')->all());
        $this->assertSame(2, $question->options()->count());

        $this->actingAs($instructor)->put(route('instructor.courses.quizzes.update', [$this->course, $final]), ['title' => 'Final exam', 'is_published' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($final->fresh()->is_published);

        $this->actingAs($instructor)->get(route('instructor.courses.quizzes.index', $this->course))->assertOk()->assertSee('Final exam')->assertSee('Week 1 check');
    }

    public function test_only_the_instructor_manages_quizzes(): void
    {
        $this->actingAs($this->student)->get(route('instructor.courses.quizzes.index', $this->course))->assertForbidden();
        $this->actingAs($this->student)->post(route('instructor.courses.quizzes.store', $this->course), ['title' => 'Mine'])->assertForbidden();
        $this->actingAs($this->student)->delete(route('instructor.courses.quizzes.questions.destroy', [$this->course, $this->quiz, $this->single]))->assertForbidden();
    }

    public function test_a_student_takes_a_quiz_without_seeing_the_answers_first(): void
    {
        $this->actingAs($this->student)->get(route('classroom.show', $this->course))->assertSee('Week 1 check');

        $attempt = $this->startAttempt();
        $page = $this->actingAs($this->student)->get(route('classroom.quizzes.show', [$this->course, $this->quiz]))->assertOk()->assertSee('What identifies a row?');
        $this->assertStringNotContainsString('is_correct', $page->getContent());
        $this->assertStringNotContainsString('DROP deletes a table.', $page->getContent());

        $this->actingAs($this->student)->post(route('classroom.quizzes.submit', [$this->course, $this->quiz, $attempt]), ['answers' => $this->answers(true, false)])
            ->assertRedirect(route('classroom.quizzes.show', [$this->course, $this->quiz, 'attempt' => $attempt->id]))
            ->assertSessionHas('info', 'You scored 33%; 60% is needed to pass.');

        $attempt->refresh();
        $this->assertSame(['1.00', '3.00', 33, false, 60], [$attempt->score, $attempt->max_score, $attempt->percent, $attempt->passed, $attempt->pass_mark]);

        // Not passed and tries left: right/wrong is shown, the right options are not.
        $review = $this->actingAs($this->student)->get(route('classroom.quizzes.show', [$this->course, $this->quiz, 'attempt' => $attempt->id]))
            ->assertSee('33%')->assertSee('Not passed yet')->assertSee('DROP deletes a table.');
        $this->assertStringContainsString('The right answers are shown once you pass', $review->getContent());

        $second = $this->startAttempt();
        $this->actingAs($this->student)->post(route('classroom.quizzes.submit', [$this->course, $this->quiz, $second]), ['answers' => $this->answers(true, true)])
            ->assertSessionHas('success', 'You passed with 100%. Well done!');

        $this->actingAs($this->student)->get(route('classroom.quizzes.show', [$this->course, $this->quiz]))->assertSee("You've passed this quiz", false);
        $this->actingAs($this->student)->get(route('classroom.show', $this->course))->assertSee('100%');
    }

    public function test_answers_to_other_questions_or_options_are_ignored_and_one_answer_questions_take_one(): void
    {
        $attempt = $this->startAttempt();
        $other = QuizQuestion::factory()->withOptions()->create();
        $singleOptions = $this->single->options()->pluck('id')->all();

        $this->actingAs($this->student)->post(route('classroom.quizzes.submit', [$this->course, $this->quiz, $attempt]), ['answers' => [
            $this->single->id => $singleOptions, // every option ticked on a one-answer question: only the first counts
            $other->id => $other->options()->pluck('id')->all(),
        ]]);

        $this->assertSame([$this->single->id => [$singleOptions[0]]], $attempt->fresh()->answers);
    }

    public function test_attempt_limits_and_late_answers(): void
    {
        $this->quiz->update(['max_attempts' => 1, 'time_limit_minutes' => 10]);
        $attempt = $this->startAttempt();

        $this->travel(13)->minutes();
        $this->actingAs($this->student)->post(route('classroom.quizzes.submit', [$this->course, $this->quiz, $attempt]), ['answers' => $this->answers(true, true)]);

        $this->assertSame(0, $attempt->fresh()->percent, 'Answers sent after the time limit and grace period count as unanswered.');
        $this->actingAs($this->student)->post(route('classroom.quizzes.start', [$this->course, $this->quiz]))->assertSessionHas('error', 'You have no attempts left for this quiz.');

        // With no tries left, the review shows the right answers.
        $this->actingAs($this->student)->get(route('classroom.quizzes.show', [$this->course, $this->quiz, 'attempt' => $attempt->id]))
            ->assertDontSee('The right answers are shown once you pass');
    }

    public function test_an_attempt_within_the_grace_period_counts(): void
    {
        $this->quiz->update(['time_limit_minutes' => 10]);
        $attempt = $this->startAttempt();

        $this->travel(11)->minutes();
        $this->actingAs($this->student)->post(route('classroom.quizzes.submit', [$this->course, $this->quiz, $attempt]), ['answers' => $this->answers(true, true)]);

        $this->assertSame(100, $attempt->fresh()->percent);
    }

    public function test_draft_quizzes_and_outsiders_are_kept_out(): void
    {
        $draft = CourseQuiz::factory()->for($this->course)->draft()->create(['course_section_id' => $this->section->id, 'title' => 'Hidden quiz']);

        $this->actingAs($this->student)->get(route('classroom.show', $this->course))->assertDontSee('Hidden quiz');
        $this->actingAs($this->student)->get(route('classroom.quizzes.show', [$this->course, $draft]))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('classroom.quizzes.show', [$this->course, $this->quiz]))->assertForbidden();

        $otherStudent = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($otherStudent)->approved()->create();
        $attempt = $this->startAttempt();
        $this->actingAs($otherStudent)->post(route('classroom.quizzes.submit', [$this->course, $this->quiz, $attempt]), ['answers' => []])->assertNotFound();

        $this->actingAs($this->course->instructor)->get(route('classroom.quizzes.show', [$this->course, $this->quiz]))
            ->assertRedirect(route('instructor.courses.quizzes.edit', [$this->course, $this->quiz]));
    }

    public function test_the_instructor_sees_each_students_best_result_and_the_pass_mark_is_set_per_course(): void
    {
        QuizAttempt::factory()->for($this->quiz, 'quiz')->for(CourseEnrollment::sole(), 'enrollment')->submitted(40, false)->create();
        QuizAttempt::factory()->for($this->quiz, 'quiz')->for(CourseEnrollment::sole(), 'enrollment')->submitted(80, true)->create();

        $this->actingAs($this->course->instructor)->get(route('instructor.courses.quizzes.results', [$this->course, $this->quiz]))
            ->assertOk()
            ->assertSee($this->student->name)
            ->assertSee('80%')
            ->assertSee('Passed');

        $this->course->update(['pass_mark' => 90]);
        $attempt = $this->startAttempt();
        $this->actingAs($this->student)->post(route('classroom.quizzes.submit', [$this->course, $this->quiz, $attempt]), ['answers' => $this->answers(false, true)]);
        $this->assertFalse($attempt->fresh()->passed);
        $this->assertSame(90, $attempt->fresh()->pass_mark);
    }
}
