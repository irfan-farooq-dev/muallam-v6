<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseQuiz;
use App\Models\Course\QuizAttempt;
use App\Services\Course\CourseCompletion;
use App\Services\Course\QuizAttempts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * A student taking a quiz in the classroom: the start page with past attempts, the questions (with a countdown when
 * timed), and the review of a submitted attempt. Right answers are shown once the student passed or has no tries left.
 */
class StudentQuizController extends Controller
{
    public function __construct(private QuizAttempts $attempts, private CourseCompletion $completion) {}

    public function show(Request $request, Course $course, CourseQuiz $quiz): View|RedirectResponse
    {
        Gate::authorize('accessClassroom', $course);

        if ($request->user()->can('manage', $course)) {
            return redirect()->route('instructor.courses.quizzes.edit', [$course, $quiz]);
        }

        $enrollment = $this->enrollment($request, $course, $quiz);
        $open = $this->attempts->openAttempt($quiz, $enrollment);
        $history = $this->attempts->submittedAttempts($quiz, $enrollment);
        $attemptsLeft = $this->attempts->attemptsLeft($quiz, $enrollment);
        $review = $history->firstWhere('id', $request->integer('attempt')) ?? null;

        return view('courses.quiz', [
            'course' => $course,
            'quiz' => $quiz->loadCount('questions'),
            'open' => $open,
            'questions' => $open ? $this->attempts->questionsFor($open->setRelation('quiz', $quiz)) : collect(),
            'history' => $history,
            'attemptsLeft' => $attemptsLeft,
            'hasPassed' => $history->contains(fn (QuizAttempt $attempt): bool => (bool) $attempt->passed),
            'review' => $review,
            'reviewQuestions' => $review ? $quiz->questions()->with('options')->get() : collect(),
            'reviewMarks' => $review ? $this->attempts->mark($quiz->load('questions.options'), $review->answers ?? []) : null,
            'showRightAnswers' => $history->contains(fn (QuizAttempt $attempt): bool => (bool) $attempt->passed) || $attemptsLeft === 0,
        ]);
    }

    public function start(Request $request, Course $course, CourseQuiz $quiz): RedirectResponse
    {
        Gate::authorize('accessClassroom', $course);
        $enrollment = $this->enrollment($request, $course, $quiz);

        if ($this->attempts->start($quiz, $enrollment) === null) {
            return back()->with('error', 'You have no attempts left for this quiz.');
        }

        return redirect()->route('classroom.quizzes.show', [$course, $quiz]);
    }

    public function submit(Request $request, Course $course, CourseQuiz $quiz, QuizAttempt $attempt): RedirectResponse
    {
        Gate::authorize('accessClassroom', $course);
        $enrollment = $this->enrollment($request, $course, $quiz);
        abort_unless($attempt->course_quiz_id === $quiz->getKey() && $attempt->course_enrollment_id === $enrollment->getKey(), 404);

        if ($attempt->isSubmitted()) {
            return redirect()->route('classroom.quizzes.show', [$course, $quiz, 'attempt' => $attempt->getKey()]);
        }

        $request->validate(['answers' => ['nullable', 'array'], 'answers.*' => ['array'], 'answers.*.*' => ['integer']]);
        $this->attempts->submit($attempt->setRelation('quiz', $quiz), (array) $request->input('answers', []));
        $finishedNow = $attempt->passed && $this->finishesCourse($enrollment, $course);

        return redirect()->route('classroom.quizzes.show', [$course, $quiz, 'attempt' => $attempt->getKey()])->with(
            $attempt->passed ? 'success' : 'info',
            match (true) {
                $finishedNow => "You passed with {$attempt->percent}% and have finished the course. Congratulations!",
                (bool) $attempt->passed => "You passed with {$attempt->percent}%. Well done!",
                default => "You scored {$attempt->percent}%; {$attempt->pass_mark}% is needed to pass.",
            },
        );
    }

    private function finishesCourse(CourseEnrollment $enrollment, Course $course): bool
    {
        return $this->completion->refresh($enrollment->setRelation('course', $course));
    }

    /**
     * Only approved students take quizzes, and only published ones.
     */
    private function enrollment(Request $request, Course $course, CourseQuiz $quiz): CourseEnrollment
    {
        abort_unless($quiz->is_published, 404);

        $enrollment = $this->attempts->enrollmentFor($course, $request->user());
        abort_if($enrollment === null, 403, 'Only enrolled students take quizzes.');

        return $enrollment;
    }
}
