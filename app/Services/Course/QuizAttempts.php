<?php

namespace App\Services\Course;

use App\Enums\Course\EnrollmentStatus;
use App\Enums\Course\QuestionType;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseQuiz;
use App\Models\Course\QuizAttempt;
use App\Models\Course\QuizOption;
use App\Models\Course\QuizQuestion;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Taking quizzes: starting (or resuming) an attempt, marking it, and each student's results. A question scores its
 * points only when exactly the right options are chosen. Time limits are checked on the server with a short grace
 * period for slow connections; answers sent later than that count as unanswered.
 */
class QuizAttempts
{
    public const LATE_GRACE_SECONDS = 120;

    public function enrollmentFor(Course $course, User $user): ?CourseEnrollment
    {
        return $course->enrollments()->whereBelongsTo($user)->where('status', EnrollmentStatus::Approved)->first();
    }

    /**
     * @return Collection<int, QuizAttempt> Submitted attempts, newest first.
     */
    public function submittedAttempts(CourseQuiz $quiz, CourseEnrollment $enrollment): Collection
    {
        return $quiz->attempts()->whereBelongsTo($enrollment, 'enrollment')->whereNotNull('submitted_at')->latest('submitted_at')->latest('id')->get();
    }

    public function openAttempt(CourseQuiz $quiz, CourseEnrollment $enrollment): ?QuizAttempt
    {
        $attempt = $quiz->attempts()->whereBelongsTo($enrollment, 'enrollment')->whereNull('submitted_at')->latest('id')->first();

        // An attempt whose time ran out long ago is closed with what was saved (nothing), so a new one can start.
        if ($attempt !== null && $this->isPastGrace($attempt->setRelation('quiz', $quiz))) {
            $this->submit($attempt, []);

            return null;
        }

        return $attempt;
    }

    /**
     * How many more tries the student has; null when there is no limit.
     */
    public function attemptsLeft(CourseQuiz $quiz, CourseEnrollment $enrollment): ?int
    {
        if ($quiz->max_attempts === null) {
            return null;
        }

        return max(0, $quiz->max_attempts - $quiz->attempts()->whereBelongsTo($enrollment, 'enrollment')->whereNotNull('submitted_at')->count());
    }

    /**
     * Starts a new attempt, or returns the one already open.
     */
    public function start(CourseQuiz $quiz, CourseEnrollment $enrollment): ?QuizAttempt
    {
        if (($open = $this->openAttempt($quiz, $enrollment)) !== null) {
            return $open;
        }

        if ($this->attemptsLeft($quiz, $enrollment) === 0 || ! $quiz->questions()->exists()) {
            return null;
        }

        $attempt = new QuizAttempt;
        $attempt->forceFill([
            'course_quiz_id' => $quiz->getKey(),
            'course_enrollment_id' => $enrollment->getKey(),
            'started_at' => now(),
        ])->save();

        return $attempt;
    }

    /**
     * Marks and closes an attempt. $answers: question id => option id or list of option ids.
     *
     * @param  array<int|string, mixed>  $answers
     */
    public function submit(QuizAttempt $attempt, array $answers): QuizAttempt
    {
        $quiz = $attempt->quiz->loadMissing('questions.options', 'course');
        $answers = $this->isPastGrace($attempt) ? [] : $this->cleanAnswers($quiz, $answers);
        $marked = $this->mark($quiz, $answers);
        $passMark = (int) $quiz->course->pass_mark;

        $attempt->forceFill([
            'answers' => $answers,
            'score' => $marked['score'],
            'max_score' => $marked['max'],
            'percent' => $marked['percent'],
            'passed' => $marked['percent'] >= $passMark,
            'pass_mark' => $passMark,
            'submitted_at' => now(),
        ])->save();

        return $attempt;
    }

    /**
     * @param  array<int|string, list<int>>  $answers
     * @return array{score: int, max: int, percent: int, correct: array<int, bool>}
     */
    public function mark(CourseQuiz $quiz, array $answers): array
    {
        $score = 0;
        $max = 0;
        $correct = [];

        foreach ($quiz->questions as $question) {
            $max += $question->points;
            $right = $question->options->where('is_correct', true)->pluck('id')->sort()->values()->all();
            $chosen = collect($answers[$question->id] ?? [])->map(fn ($id): int => (int) $id)->sort()->values()->all();
            $correct[$question->id] = $right !== [] && $chosen === $right;
            $score += $correct[$question->id] ? $question->points : 0;
        }

        return [
            'score' => $score,
            'max' => $max,
            'percent' => $max === 0 ? 0 : (int) floor($score * 100 / $max),
            'correct' => $correct,
        ];
    }

    /**
     * The questions in the order this attempt shows them (shuffled per attempt when the quiz asks for it).
     *
     * @return Collection<int, QuizQuestion>
     */
    public function questionsFor(QuizAttempt $attempt): Collection
    {
        $quiz = $attempt->quiz->loadMissing('questions.options');

        if (! $quiz->shuffle_questions) {
            return $quiz->questions;
        }

        $order = fn (int $id): int => crc32($attempt->getKey().'-'.$id);

        return $quiz->questions
            ->each(fn (QuizQuestion $question) => $question->setRelation('options', $question->options->sortBy(fn (QuizOption $option): int => $order($option->id))->values()))
            ->sortBy(fn (QuizQuestion $question): int => $order($question->id))
            ->values();
    }

    /**
     * Each quiz's result for one student (best submitted attempt), for the classroom.
     *
     * @return Collection<int, array{best: QuizAttempt|null, passed: bool, in_progress: bool}>
     */
    public function resultsFor(Course $course, CourseEnrollment $enrollment): Collection
    {
        $attempts = QuizAttempt::query()
            ->whereBelongsTo($enrollment, 'enrollment')
            ->whereIn('course_quiz_id', $course->quizzes()->select('id'))
            ->get()
            ->groupBy('course_quiz_id');

        return $attempts->map(fn (Collection $group): array => [
            'best' => $group->whereNotNull('submitted_at')->sortByDesc('percent')->first(),
            'passed' => $group->contains(fn (QuizAttempt $attempt): bool => $attempt->passed === true),
            'in_progress' => $group->contains(fn (QuizAttempt $attempt): bool => $attempt->submitted_at === null),
        ]);
    }

    private function isPastGrace(QuizAttempt $attempt): bool
    {
        $deadline = $attempt->deadline();

        return $deadline !== null && now()->greaterThan($deadline->copy()->addSeconds(self::LATE_GRACE_SECONDS));
    }

    /**
     * Keeps only real questions and their own options; one option at most for one-answer questions.
     *
     * @param  array<int|string, mixed>  $answers
     * @return array<int, list<int>>
     */
    private function cleanAnswers(CourseQuiz $quiz, array $answers): array
    {
        $clean = [];

        foreach ($quiz->questions as $question) {
            $given = collect((array) ($answers[$question->id] ?? []))
                ->map(fn ($id): int => (int) $id)
                ->intersect($question->options->pluck('id'))
                ->unique()
                ->values();

            if ($question->type === QuestionType::Single) {
                $given = $given->take(1);
            }

            if ($given->isNotEmpty()) {
                $clean[$question->id] = $given->all();
            }
        }

        return $clean;
    }
}
