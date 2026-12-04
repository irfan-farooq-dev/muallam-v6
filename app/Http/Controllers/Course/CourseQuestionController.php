<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\Course\CourseQuestion;
use App\Models\Course\CourseQuestionReply;
use App\Services\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The course's Q&A in the classroom: students ask the instructor, and everyone in the course can read and reply,
 * so the same question isn't answered twice. A question is "answered" once the instructor or an admin replies.
 * Authors delete their own posts; the instructor and admins can delete any.
 */
class CourseQuestionController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(private readonly Notifier $notifier) {}

    public function index(Request $request, Course $course): View
    {
        Gate::authorize('accessClassroom', $course);
        $filter = in_array($request->query('show'), ['unanswered', 'mine'], true) ? $request->query('show') : 'all';

        return view('courses.questions.index', [
            'course' => $course,
            'filter' => $filter,
            'questions' => $course->questions()
                ->with(['user:id,name,slug,avatar', 'lecture:id,title'])
                ->when($filter === 'unanswered', fn ($query) => $query->whereNull('answered_at'))
                ->when($filter === 'mine', fn ($query) => $query->whereBelongsTo($request->user()))
                ->latest('last_activity_at')
                ->latest('id')
                ->paginate(self::PER_PAGE)
                ->withQueryString(),
            'unansweredCount' => $course->questions()->whereNull('answered_at')->count(),
            'lectures' => $course->load('sections.lectures:id,course_section_id,title')->sections->flatMap->lectures,
            'aboutLecture' => $request->integer('lecture') ?: null,
            'canManage' => $request->user()->can('manage', $course),
        ]);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('accessClassroom', $course);

        $validated = $request->validateWithBag('question', [
            'title' => ['required', 'string', 'max:'.CourseQuestion::TITLE_MAX],
            'body' => ['required', 'string', 'max:'.CourseQuestion::BODY_MAX],
            'course_lecture_id' => ['nullable', 'integer', Rule::exists('course_lectures', 'id')->whereIn(
                'course_section_id', $course->sections()->pluck('id')->all(),
            )],
        ], [
            'title.required' => 'Sum up your question in a line.',
            'body.required' => 'Add the details: what you tried and where you got stuck.',
        ]);

        $question = $course->questions()->make($validated);
        $question->user_id = $request->user()->getKey();
        $question->last_activity_at = now();
        $question->save();

        $this->notifier->questionAsked($question);

        return redirect()->route('classroom.questions.show', [$course, $question])->with('success', 'Your question is posted. You will be notified of replies.');
    }

    public function show(Request $request, Course $course, CourseQuestion $question): View
    {
        Gate::authorize('accessClassroom', $course);

        return view('courses.questions.show', [
            'course' => $course,
            'question' => $question->load(['user:id,name,slug,avatar', 'lecture:id,title', 'replies.user:id,name,slug,avatar']),
            'canManage' => $request->user()->can('manage', $course),
        ]);
    }

    public function reply(Request $request, Course $course, CourseQuestion $question): RedirectResponse
    {
        Gate::authorize('accessClassroom', $course);
        $validated = $request->validateWithBag('reply', ['body' => ['required', 'string', 'max:'.CourseQuestionReply::BODY_MAX]], ['body.required' => 'Write your reply first.']);

        $reply = DB::transaction(function () use ($request, $course, $question, $validated): CourseQuestionReply {
            $reply = $question->replies()->make(['body' => trim($validated['body'])]);
            $reply->user_id = $request->user()->getKey();
            $reply->save();

            $question->forceFill([
                'replies_count' => $question->replies_count + 1,
                'last_activity_at' => now(),
                'answered_at' => $question->answered_at ?? ($request->user()->can('manage', $course) ? now() : null),
            ])->save();

            return $reply;
        });

        $this->notifier->questionAnswered($reply);

        return redirect()->to(route('classroom.questions.show', [$course, $question]).'#reply-'.$reply->getKey())->with('success', 'Your reply is posted.');
    }

    public function destroy(Request $request, Course $course, CourseQuestion $question): RedirectResponse
    {
        Gate::authorize('accessClassroom', $course);
        abort_unless($question->user_id === $request->user()->getKey() || $request->user()->can('manage', $course), 403);

        $question->delete();

        return redirect()->route('classroom.questions.index', $course)->with('success', 'The question is deleted.');
    }

    public function destroyReply(Request $request, Course $course, CourseQuestion $question, CourseQuestionReply $reply): RedirectResponse
    {
        Gate::authorize('accessClassroom', $course);
        abort_unless($reply->user_id === $request->user()->getKey() || $request->user()->can('manage', $course), 403);

        DB::transaction(function () use ($course, $question, $reply): void {
            $reply->delete();
            $remaining = $question->replies()->with('user')->get();

            $question->forceFill([
                'replies_count' => $remaining->count(),
                // Still answered only if a reply from the instructor or an admin is left.
                'answered_at' => $remaining->contains(fn (CourseQuestionReply $item): bool => $item->user?->can('manage', $course) ?? false)
                    ? $question->answered_at
                    : null,
            ])->save();
        });

        return redirect()->route('classroom.questions.show', [$course, $question])->with('success', 'The reply is deleted.');
    }
}
