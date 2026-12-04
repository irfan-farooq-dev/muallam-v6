<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Course\SaveQuizRequest;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseQuiz;
use App\Models\Course\QuizAttempt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Instructor studio > Quizzes: section quizzes and the final quiz, their questions (InstructorQuizQuestionController)
 * and each student's results.
 */
class InstructorQuizController extends Controller
{
    public function index(Course $course): View
    {
        Gate::authorize('manage', $course);

        return view('courses.instructor.quizzes.index', [
            'course' => $course->load('sections'),
            'quizzes' => $course->quizzes()->withCount(['questions', 'attempts as submitted_count' => fn ($query) => $query->whereNotNull('submitted_at')])->get(),
            'canEdit' => Gate::allows('update', $course),
        ]);
    }

    public function create(Request $request, Course $course): View
    {
        Gate::authorize('update', $course);

        return view('courses.instructor.quizzes.form', [
            'course' => $course->load('sections'),
            'quiz' => new CourseQuiz([
                'course_section_id' => $request->integer('section') ?: null,
                'is_required' => true,
            ]),
        ]);
    }

    public function store(SaveQuizRequest $request, Course $course): RedirectResponse
    {
        $quiz = new CourseQuiz($request->quizAttributes());
        $quiz->course()->associate($course);
        $quiz->sort_order = (int) $course->quizzes()->max('sort_order') + 1;
        $quiz->save();

        return redirect()->route('instructor.courses.quizzes.edit', [$course, $quiz])
            ->with('success', "“{$quiz->title}” is saved. Add its questions, then publish it.");
    }

    /**
     * The quiz details and its question builder.
     */
    public function edit(Course $course, CourseQuiz $quiz): View
    {
        Gate::authorize('manage', $course);

        return view('courses.instructor.quizzes.form', [
            'course' => $course->load('sections'),
            'quiz' => $quiz->load('questions.options'),
            'submittedCount' => $quiz->attempts()->whereNotNull('submitted_at')->count(),
            'canEdit' => Gate::allows('update', $course),
        ]);
    }

    public function update(SaveQuizRequest $request, Course $course, CourseQuiz $quiz): RedirectResponse
    {
        $quiz->update($request->quizAttributes());

        return redirect()->route('instructor.courses.quizzes.edit', [$course, $quiz])->with('success', $quiz->is_published
            ? "“{$quiz->title}” is saved and visible to your students."
            : "“{$quiz->title}” is saved. Students can't see it until you publish it.");
    }

    public function destroy(Course $course, CourseQuiz $quiz): RedirectResponse
    {
        Gate::authorize('update', $course);

        $quiz->delete();

        return redirect()->route('instructor.courses.quizzes.index', $course)->with('success', "“{$quiz->title}” and its results were deleted.");
    }

    /**
     * Every approved student's attempts and best score.
     */
    public function results(Course $course, CourseQuiz $quiz): View
    {
        Gate::authorize('manage', $course);

        $attempts = $quiz->attempts()->whereNotNull('submitted_at')->get()->groupBy('course_enrollment_id');
        $students = $course->enrollments()
            ->where('status', EnrollmentStatus::Approved)
            ->with('user:id,name,email,avatar')
            ->get()
            ->sortBy(fn (CourseEnrollment $enrollment): string => $enrollment->user->name)
            ->map(fn (CourseEnrollment $enrollment): array => [
                'enrollment' => $enrollment,
                'attempts' => $attempts->get($enrollment->id, collect())->count(),
                'best' => $attempts->get($enrollment->id, collect())->sortByDesc('percent')->first(),
                'last' => $attempts->get($enrollment->id, collect())->max('submitted_at'),
            ])
            ->values();

        $bests = $students->pluck('best')->filter();

        return view('courses.instructor.quizzes.results', [
            'course' => $course,
            'quiz' => $quiz,
            'students' => $students,
            'average' => $bests->isEmpty() ? null : (int) round($bests->avg('percent')),
            'passedCount' => $bests->filter(fn (QuizAttempt $attempt): bool => $attempt->passed)->count(),
        ]);
    }
}
