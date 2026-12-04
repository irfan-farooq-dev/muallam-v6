<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Course\ChangeRequestStatus;
use App\Http\Controllers\Controller;
use App\Models\Course\CourseChangeRequest;
use App\Services\Course\CourseChangeRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin > Course changes: instructors' requests to change the main details of approved courses, with the current and
 * proposed values side by side. Approving applies them at once; turning one down needs a note for the instructor.
 */
class CourseChangeRequestController extends Controller
{
    private const RECENT = 20;

    public function __construct(private readonly CourseChangeRequests $changeRequests) {}

    public function index(): View
    {
        return view('admin.course-changes.index', [
            'pending' => CourseChangeRequest::query()
                ->with(['course:id,title,slug,currency,thumbnail', 'user:id,name,email'])
                ->where('status', ChangeRequestStatus::Pending)
                ->oldest()
                ->get(),
            'recent' => CourseChangeRequest::query()
                ->with(['course:id,title,slug', 'user:id,name', 'reviewedBy:id,name'])
                ->whereIn('status', [ChangeRequestStatus::Approved, ChangeRequestStatus::Rejected])
                ->latest('reviewed_at')
                ->limit(self::RECENT)
                ->get(),
            'labels' => CourseChangeRequests::labels(),
        ]);
    }

    public function approve(Request $request, CourseChangeRequest $changeRequest): RedirectResponse
    {
        abort_unless($changeRequest->isPending(), 409, 'This request was already decided.');
        $validated = $request->validate(['review_note' => ['nullable', 'string', 'max:2000']]);

        $this->changeRequests->approve($changeRequest, $request->user(), trim((string) ($validated['review_note'] ?? '')) ?: null);

        return redirect()->route('admin.course-changes.index')->with('success', "The changes to “{$changeRequest->course->title}” are applied.");
    }

    public function reject(Request $request, CourseChangeRequest $changeRequest): RedirectResponse
    {
        abort_unless($changeRequest->isPending(), 409, 'This request was already decided.');
        $validated = $request->validate(
            ['review_note' => ['required', 'string', 'min:10', 'max:2000']],
            ['review_note.required' => 'Tell the instructor why the changes are not approved.', 'review_note.min' => 'Please write a little more for the instructor (at least 10 characters).'],
        );

        $this->changeRequests->reject($changeRequest, $request->user(), trim($validated['review_note']));

        return redirect()->route('admin.course-changes.index')->with('success', "The changes to “{$changeRequest->course->title}” were turned down.");
    }
}
