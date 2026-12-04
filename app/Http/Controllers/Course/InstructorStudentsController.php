<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Enums\NotificationKind;
use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Services\Course\CourseFiles;
use App\Services\Course\CourseProgress;
use App\Services\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Instructor studio > Students: approving or turning down enrolments, and moving the course through its life
 * (start classes once enough students are in, mark it completed, or cancel it with a reason).
 */
class InstructorStudentsController extends Controller
{
    public function __construct(private Notifier $notifier, private CourseProgress $progress) {}

    public function index(Course $course): View
    {
        Gate::authorize('manage', $course);

        $enrollments = $course->enrollments()->with('user:id,name,slug,email,avatar')->latest()->get();
        $approved = $enrollments->where('status', EnrollmentStatus::Approved)->sortBy(fn (CourseEnrollment $enrollment) => $enrollment->user->name)->values();

        return view('courses.instructor.students', [
            'course' => $course,
            'pending' => $enrollments->where('status', EnrollmentStatus::Pending)->values(),
            'approved' => $approved,
            'progress' => $this->progress->forEnrollments($approved),
            'others' => $enrollments->whereNotIn('status', [EnrollmentStatus::Pending, EnrollmentStatus::Approved])->values(),
            'approvedCount' => $course->approvedStudentsCount(),
        ]);
    }

    public function approve(Request $request, Course $course, CourseEnrollment $enrollment): RedirectResponse
    {
        $this->authorizeDecision($course, $enrollment);

        if ($course->isFull()) {
            return back()->with('error', 'The course is full. Raise the maximum number of students first.');
        }

        $enrollment->forceFill([
            'status' => EnrollmentStatus::Approved,
            'fee_paid' => $course->is_free ? 0 : $course->fee_amount,
            'currency' => $course->is_free ? null : $course->currency,
            'approved_at' => now(),
            'approved_by' => $request->user()->getKey(),
            'note' => null,
        ])->save();

        $this->notifier->enrollmentApproved($enrollment);

        return back()->with('success', "{$enrollment->user->name} is now enrolled.");
    }

    public function reject(Request $request, Course $course, CourseEnrollment $enrollment): RedirectResponse
    {
        $this->authorizeDecision($course, $enrollment);
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        $enrollment->forceFill(['status' => EnrollmentStatus::Rejected, 'note' => trim((string) ($validated['note'] ?? '')) ?: null])->save();
        $this->notifier->enrollmentRejected($enrollment);

        return back()->with('success', "{$enrollment->user->name}'s request was turned down.");
    }

    /**
     * The receipt a student uploaded with their request.
     */
    public function proof(Course $course, CourseEnrollment $enrollment): StreamedResponse
    {
        Gate::authorize('manage', $course);
        abort_unless($enrollment->payment_proof_path && Storage::disk(CourseFiles::DISK)->exists($enrollment->payment_proof_path), 404);

        $extension = pathinfo($enrollment->payment_proof_path, PATHINFO_EXTENSION);

        return Storage::disk(CourseFiles::DISK)->download(
            $enrollment->payment_proof_path,
            str($enrollment->user->name)->slug()->append("-receipt.{$extension}")->toString(),
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    /**
     * Classes start once the minimum number of students is enrolled.
     */
    public function start(Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_unless($course->status === CourseStatus::Enrolling && ! $course->isSelfPaced(), 409);

        if (! $course->canStartClasses()) {
            return back()->with('error', "Classes can start once {$course->min_students} students are enrolled ({$course->approvedStudentsCount()} so far). You can move the start date or lower the minimum in Details, or cancel the course.");
        }

        $course->forceFill(['status' => CourseStatus::InProgress])->save();
        $this->notifier->courseChanged($course, NotificationKind::CourseStarted, "Classes have started in “{$course->title}”");

        return back()->with('success', 'Classes have started. Your students were notified.');
    }

    public function complete(Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        // A self-paced course never "starts", so it can be closed straight from enrolling.
        abort_unless($course->status === CourseStatus::InProgress || ($course->isSelfPaced() && $course->status === CourseStatus::Enrolling), 409);

        $course->forceFill(['status' => CourseStatus::Completed])->save();

        return back()->with('success', $course->isSelfPaced()
            ? 'The course is closed to new students. Enrolled students keep their access to the classroom.'
            : 'The course is marked as completed. Students keep their access to the classroom.');
    }

    /**
     * Cancels the course (for example when too few students enrolled): every enrolment and request is cancelled
     * and the students are told why. Refunds are handled outside the site.
     */
    public function cancel(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_unless(in_array($course->status, [CourseStatus::Enrolling, CourseStatus::InProgress], true), 409);

        $validated = $request->validate(
            ['reason' => ['required', 'string', 'min:10', 'max:1000']],
            ['reason.required' => 'Tell your students why the course is cancelled.', 'reason.min' => 'Please write a little more for your students (at least 10 characters).'],
        );

        DB::transaction(function () use ($course, $validated): void {
            $this->notifier->courseChanged(
                $course,
                NotificationKind::CourseCancelled,
                "“{$course->title}” was cancelled",
                trim($validated['reason']),
                [EnrollmentStatus::Approved, EnrollmentStatus::Pending],
            );

            $course->enrollments()
                ->whereIn('status', [EnrollmentStatus::Approved, EnrollmentStatus::Pending])
                ->update(['status' => EnrollmentStatus::Cancelled, 'note' => trim($validated['reason']), 'updated_at' => now()]);
            $course->forceFill(['status' => CourseStatus::Cancelled, 'is_featured' => false])->save();
        });

        return redirect()->route('instructor.courses.students', $course)
            ->with('success', 'The course is cancelled and your students were told. Refund anyone who paid, outside the site.');
    }

    /**
     * Only enrolment requests that are still waiting can be approved or turned down.
     */
    private function authorizeDecision(Course $course, CourseEnrollment $enrollment): void
    {
        Gate::authorize('update', $course);
        abort_unless($enrollment->status === EnrollmentStatus::Pending, 409, 'This request was already decided.');
        abort_unless(in_array($course->status, [CourseStatus::Enrolling, CourseStatus::InProgress], true), 409, 'This course no longer takes students.');
    }
}
