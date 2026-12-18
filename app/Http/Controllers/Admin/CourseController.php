<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Course\ClassSessionStatus;
use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Services\Course\CourseReadiness;
use App\Services\Notifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin > Courses: every course on the site, the review queue (approve or send back), featuring and archiving.
 */
class CourseController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private Notifier $notifier) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $status = CourseStatus::tryFrom((string) $request->query('status'));

        $courses = Course::query()
            ->with(['instructor:id,name,slug', 'category:id,name'])
            ->withCount(['enrollments as students_count' => fn ($query) => $query->where('status', EnrollmentStatus::Approved)])
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $match) => $match->where('title', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhereHas('instructor', fn (Builder $instructor) => $instructor->where('name', 'like', $like)));
            })
            // Waiting for review first, then the most recently changed.
            ->orderByRaw('case when status = ? then 0 else 1 end', [CourseStatus::PendingReview->value])
            ->latest('updated_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.courses.index', [
            'courses' => $courses,
            'filters' => ['search' => $search, 'status' => $status?->value ?? ''],
            'statuses' => CourseStatus::cases(),
            'pendingCount' => Course::where('status', CourseStatus::PendingReview)->count(),
        ]);
    }

    public function show(Course $course, CourseReadiness $readiness): View
    {
        return view('admin.courses.show', [
            'course' => $course->load(['instructor', 'category', 'approvedBy:id,name', 'academicTerm', 'timetableSlots'])
                ->loadCount(['enrollments as students_count' => fn ($query) => $query->where('status', EnrollmentStatus::Approved)]),
            'missing' => $readiness->missing($course),
            'pendingChange' => $course->pendingChangeRequest(),
            'schedule' => [
                'classes' => $course->classSessions()->where('status', ClassSessionStatus::Scheduled)->count(),
                'cancelled' => $course->classSessions()->where('status', ClassSessionStatus::Cancelled)->count(),
            ],
        ]);
    }

    /**
     * Lists the course: it starts accepting enrolments.
     */
    public function approve(Request $request, Course $course): RedirectResponse
    {
        abort_unless(in_array($course->status, [CourseStatus::PendingReview, CourseStatus::Draft], true), 409, 'Only a draft or a course waiting for review can be approved.');

        $course->forceFill([
            'status' => CourseStatus::Enrolling,
            'approved_at' => now(),
            'approved_by' => $request->user()->getKey(),
            'review_note' => null,
        ])->save();

        $this->notifier->courseApproved($course, $request->user());

        return redirect()->route('admin.courses.show', $course)->with('success', "“{$course->title}” approved; it is now listed and accepting enrolments.");
    }

    /**
     * Sends a course back to its instructor as a draft, with a note on what to change.
     */
    public function sendBack(Request $request, Course $course): RedirectResponse
    {
        abort_unless($course->status === CourseStatus::PendingReview, 409, 'Only a course waiting for review can be sent back.');

        $validated = $request->validate(
            ['review_note' => ['required', 'string', 'min:10', 'max:2000']],
            ['review_note.required' => 'Tell the instructor what to change.', 'review_note.min' => 'Please write a little more for the instructor (at least 10 characters).'],
        );

        $course->forceFill(['status' => CourseStatus::Draft, 'review_note' => trim($validated['review_note'])])->save();
        $this->notifier->courseReturned($course, $request->user());

        return redirect()->route('admin.courses.index')->with('success', "“{$course->title}” was sent back to its instructor.");
    }

    public function feature(Request $request, Course $course): RedirectResponse
    {
        $request->validate(['is_featured' => ['required', 'boolean']]);
        $course->forceFill(['is_featured' => $request->boolean('is_featured')])->save();

        return back()->with('success', $course->is_featured ? "“{$course->title}” is featured." : "“{$course->title}” is no longer featured.");
    }

    /**
     * Archives a course (hidden from the site, frozen for its instructor), or restores it.
     */
    public function archive(Request $request, Course $course): RedirectResponse
    {
        $request->validate(['archived' => ['required', 'boolean']]);

        if ($request->boolean('archived')) {
            $course->forceFill(['status' => CourseStatus::Archived, 'is_featured' => false])->save();

            return back()->with('success', "“{$course->title}” archived; it is hidden from the site.");
        }

        abort_unless($course->status === CourseStatus::Archived, 409);
        // Approved courses come back listed; never-approved ones come back as drafts.
        $course->forceFill(['status' => $course->approved_at ? CourseStatus::Enrolling : CourseStatus::Draft])->save();

        return back()->with('success', "“{$course->title}” restored as “{$course->status->label()}”.");
    }
}
