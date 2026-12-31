<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Enums\NotificationKind;
use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CoursePromoCode;
use App\Services\Course\CourseCompletion;
use App\Services\Course\CourseFiles;
use App\Services\Course\CourseProgress;
use App\Services\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Instructor studio > Students: approving or turning down enrolments, and moving the course through its life
 * (start classes once enough students are in, mark it completed, or cancel it with a reason), and each student's
 * completion and certificate.
 */
class InstructorStudentsController extends Controller
{
    public function __construct(private Notifier $notifier, private CourseProgress $progress, private CourseCompletion $completion) {}

    /**
     * How the enrolled students can be listed (`?sort=`). University emails start with the roll number.
     *
     * @var array<string, string>
     */
    public const SORTS = ['name' => 'Name', 'email' => 'Email', 'newest' => 'Newest first'];

    public function index(Request $request, Course $course): View
    {
        Gate::authorize('manage', $course);

        $enrollments = $course->enrollments()->with(['user:id,name,slug,email,avatar', 'certificate'])->latest()->get();
        $sort = array_key_exists((string) $request->query('sort'), self::SORTS) ? (string) $request->query('sort') : 'name';
        $approved = $enrollments->where('status', EnrollmentStatus::Approved);
        $approved = ($sort === 'newest'
            ? $approved->sortByDesc('approved_at')
            : $approved->sortBy(fn (CourseEnrollment $enrollment): string => mb_strtolower($enrollment->user->{$sort}), SORT_NATURAL))->values();

        return view('courses.instructor.students', [
            'course' => $course,
            'pending' => $enrollments->where('status', EnrollmentStatus::Pending)->values(),
            'approved' => $approved,
            'sort' => $sort,
            'sorts' => self::SORTS,
            'progress' => $this->progress->forEnrollments($approved),
            'requirements' => $this->completion->requirementsFor($course, $approved),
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
            // A promo code on the request lowered what the student was asked to pay.
            'fee_paid' => $course->is_free ? 0 : ($enrollment->amount_due ?? $course->fee_amount),
            'currency' => $course->is_free ? null : $course->currency,
            'approved_at' => now(),
            'approved_by' => $request->user()->getKey(),
            'note' => null,
        ])->save();

        if ($enrollment->course_promo_code_id !== null) {
            CoursePromoCode::whereKey($enrollment->course_promo_code_id)->increment('used_count');
        }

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
    public function proof(Course $course, CourseEnrollment $enrollment, CourseFiles $files): StreamedResponse
    {
        Gate::authorize('manage', $course);
        abort_unless($enrollment->payment_proof_path && Storage::disk(CourseFiles::DISK)->exists($enrollment->payment_proof_path), 404);

        $extension = pathinfo($enrollment->payment_proof_path, PATHINFO_EXTENSION);

        return $files->download($enrollment->payment_proof_path, str($enrollment->user->name)->slug()->append("-receipt.{$extension}")->toString());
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

    public function complete(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        // A self-paced course never "starts", so it can be closed straight from enrolling.
        abort_unless($course->status === CourseStatus::InProgress || ($course->isSelfPaced() && $course->status === CourseStatus::Enrolling), 409);

        $course->forceFill(['status' => CourseStatus::Completed])->save();

        if ($course->isSelfPaced()) {
            return back()->with('success', 'The course is closed to new students. Enrolled students keep their access to the classroom.');
        }

        $finished = $this->completion->completeCourse($course, $request->user());
        $what = $course->gives_certificates ? 'got their certificate' : 'are marked as finished';

        return back()->with('success', "The course is marked as completed. {$finished} ".Str::plural('student', $finished)." {$what}; students keep their access to the classroom.");
    }

    /**
     * The instructor marks one student as finished (and issues their certificate), whatever the automatic rules say.
     */
    public function markCompleted(Request $request, Course $course, CourseEnrollment $enrollment): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_unless($enrollment->status === EnrollmentStatus::Approved, 409, 'Only enrolled students can finish the course.');

        $certificate = $this->completion->complete($enrollment->setRelation('course', $course), $request->user());

        return back()->with('success', $certificate
            ? "{$enrollment->user->name} has finished the course and got their certificate."
            : "{$enrollment->user->name} is marked as having finished the course.");
    }

    /**
     * Takes a student's completion back; their certificate stops being valid.
     */
    public function withdrawCompletion(Request $request, Course $course, CourseEnrollment $enrollment): RedirectResponse
    {
        Gate::authorize('update', $course);
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $this->completion->withdraw($enrollment, trim((string) ($validated['reason'] ?? '')) ?: null);

        return back()->with('success', "{$enrollment->user->name} is no longer marked as finished; their certificate is withdrawn.");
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
