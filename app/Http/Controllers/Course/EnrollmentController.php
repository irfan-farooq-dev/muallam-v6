<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Course\EnrollRequest;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Services\Course\CourseFiles;
use App\Services\Course\CoursePayments;
use App\Services\Course\CoursePricing;
use App\Services\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A student joining or leaving a course. Free courses enrol at once; paid ones wait for the instructor.
 */
class EnrollmentController extends Controller
{
    public function __construct(private Notifier $notifier, private CourseFiles $files, private CoursePricing $pricing, private CoursePayments $payments) {}

    public function store(EnrollRequest $request, Course $course): RedirectResponse
    {
        // A paid course may come with a promo code: the request records the lower amount to pay (or, at 100% off, enrols at once).
        $quote = $this->pricing->quote($course, $request->validated('promo_code'));

        if ($quote['error'] !== null) {
            return back()->withInput()->withErrors(['promo_code' => $quote['error']]);
        }

        if (! $course->is_free && $quote['total'] <= 0) {
            $this->payments->enrolFree($course, $request->user(), $quote);

            return redirect()->route('classroom.show', $course)->with('success', "You're enrolled in “{$course->title}”. Welcome to the class!");
        }

        // A member who was turned down or left before asks again on the same row (one per student per course).
        $enrollment = $course->enrollments()->whereBelongsTo($request->user())->first() ?? new CourseEnrollment;
        $oldProof = $enrollment->payment_proof_path;

        $enrollment->forceFill([
            'course_id' => $course->getKey(),
            'user_id' => $request->user()->getKey(),
            'status' => $course->is_free ? EnrollmentStatus::Approved : EnrollmentStatus::Pending,
            'fee_paid' => 0,
            'currency' => $course->is_free ? null : $course->currency,
            'course_promo_code_id' => $course->is_free ? null : $quote['promo']?->getKey(),
            'amount_due' => $course->is_free ? null : $quote['total'],
            'payment_reference' => $course->is_free ? null : $request->validated('payment_reference'),
            'payment_proof_path' => $course->is_free || ! $request->hasFile('payment_proof')
                ? null
                : $this->files->storePaymentProof($course, $request->file('payment_proof')),
            'note' => null,
            'approved_at' => $course->is_free ? now() : null,
            'approved_by' => null,
        ])->save();

        if ($oldProof !== null && $oldProof !== $enrollment->payment_proof_path) {
            $this->files->delete([$oldProof]);
        }

        $this->notifier->enrollmentCreated($enrollment);

        return $course->is_free
            ? redirect()->route('classroom.show', $course)->with('success', "You're enrolled in “{$course->title}”. Welcome to the class!")
            : redirect()->route('courses.show', $course)->with('success', "Your request to join “{$course->title}” was sent. The instructor will confirm your payment and approve it; you'll get a notification.");
    }

    /**
     * Leaving a course, or withdrawing a request that is still waiting.
     */
    public function destroy(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('leave', $course);

        $enrollment = $course->enrollments()->whereBelongsTo($request->user())->firstOrFail();
        $wasWaiting = $enrollment->status === EnrollmentStatus::Pending;
        $enrollment->forceFill(['status' => EnrollmentStatus::Dropped])->save();

        return redirect()->route('learning.index')->with('success', $wasWaiting
            ? "Your request to join “{$course->title}” was withdrawn."
            : "You left “{$course->title}”.");
    }
}
