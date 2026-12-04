<?php

namespace App\Services\Course;

use App\Enums\Course\EnrollmentStatus;
use App\Enums\Course\PaymentStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CoursePayment;
use App\Models\Course\CoursePromoCode;
use App\Models\User;
use App\Services\Notifier;
use App\Services\Payments\StripeCheckout;
use App\Services\Payments\StripeException;
use Illuminate\Support\Facades\DB;

/**
 * Card payments for courses: opening a Stripe checkout, and enrolling the student once Stripe says it is paid.
 * Fulfilment runs from the return page and from the webhook, whichever comes first; it is safe to run twice.
 */
class CoursePayments
{
    public function __construct(private StripeCheckout $stripe, private Notifier $notifier) {}

    /**
     * Records a pending payment and returns the Stripe page to send the student to.
     *
     * @param  array{list: float, discount: float, total: float, currency: string, promo: CoursePromoCode|null, error: string|null}  $quote
     *
     * @throws StripeException
     */
    public function startCheckout(Course $course, User $student, array $quote): string
    {
        $commission = (float) config('muallam.course_commission_percent', 0);
        $platformFee = round($quote['total'] * $commission / 100, 2);

        $payment = new CoursePayment;
        $payment->forceFill([
            'course_id' => $course->getKey(),
            'user_id' => $student->getKey(),
            'instructor_id' => $course->instructor_id,
            'course_promo_code_id' => $quote['promo']?->getKey(),
            'course_title' => $course->title,
            'promo_code' => $quote['promo']?->code,
            'provider' => 'stripe',
            'status' => PaymentStatus::Pending,
            'currency' => $quote['currency'],
            'list_amount' => $quote['list'],
            'discount_amount' => $quote['discount'],
            'amount' => $quote['total'],
            'commission_percent' => $commission,
            'platform_fee' => $platformFee,
            'instructor_amount' => round($quote['total'] - $platformFee, 2),
        ])->save();

        try {
            $session = $this->stripe->createSession(
                name: $course->title,
                amount: $quote['total'],
                currency: $quote['currency'],
                customerEmail: $student->email,
                successUrl: route('courses.checkout.success', $course).'?session_id={CHECKOUT_SESSION_ID}',
                cancelUrl: route('courses.checkout.cancel', $course),
                reference: (string) $payment->getKey(),
                metadata: ['payment_id' => (string) $payment->getKey(), 'course_id' => (string) $course->getKey()],
            );
        } catch (StripeException $exception) {
            $payment->forceFill(['status' => PaymentStatus::Failed])->save();

            throw $exception;
        }

        $payment->forceFill(['provider_session_id' => $session['id']])->save();

        return $session['url'];
    }

    /**
     * Enrols the student for a paid Stripe session. Returns the payment, or null when the session is unknown or unpaid.
     *
     * @param  array<string, mixed>  $session  A Checkout Session from Stripe (retrieved or from a webhook).
     */
    public function fulfil(array $session): ?CoursePayment
    {
        $sessionId = $session['id'] ?? null;

        if (! is_string($sessionId) || ($session['payment_status'] ?? null) !== 'paid') {
            return null;
        }

        $newlyPaid = false;

        $payment = DB::transaction(function () use ($session, $sessionId, &$newlyPaid): ?CoursePayment {
            $payment = CoursePayment::where('provider_session_id', $sessionId)->lockForUpdate()->first();

            if ($payment === null || $payment->status === PaymentStatus::Paid) {
                return $payment;
            }

            // The amount Stripe took must be the amount we asked for.
            if ((int) ($session['amount_total'] ?? -1) !== StripeCheckout::minorUnits((float) $payment->amount)
                || strtoupper((string) ($session['currency'] ?? '')) !== $payment->currency) {
                report(new StripeException("Stripe session {$sessionId} does not match payment {$payment->getKey()}."));

                return null;
            }

            $enrollment = $this->enrol($payment);
            $payment->forceFill([
                'status' => PaymentStatus::Paid,
                'provider_payment_id' => is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : null,
                'course_enrollment_id' => $enrollment?->getKey(),
                'paid_at' => now(),
            ])->save();

            if ($payment->course_promo_code_id !== null) {
                CoursePromoCode::whereKey($payment->course_promo_code_id)->increment('used_count');
            }

            $newlyPaid = $enrollment !== null;

            return $payment;
        });

        if ($newlyPaid && $payment?->enrollment !== null) {
            $this->notifier->enrollmentCreated($payment->enrollment);
        }

        return $payment;
    }

    /**
     * The student left the Stripe page without paying and it timed out.
     *
     * @param  array<string, mixed>  $session
     */
    public function expire(array $session): void
    {
        CoursePayment::where('provider_session_id', (string) ($session['id'] ?? ''))
            ->where('status', PaymentStatus::Pending)
            ->update(['status' => PaymentStatus::Expired]);
    }

    /**
     * A promo code that takes the whole fee off: enrol at once, nothing to pay.
     *
     * @param  array{list: float, discount: float, total: float, currency: string, promo: CoursePromoCode|null, error: string|null}  $quote
     */
    public function enrolFree(Course $course, User $student, array $quote): CourseEnrollment
    {
        $enrollment = DB::transaction(function () use ($course, $student, $quote): CourseEnrollment {
            $enrollment = $this->approvedEnrollment($course, $student, 0, $quote['promo']?->getKey());

            if ($quote['promo'] !== null) {
                $quote['promo']->increment('used_count');
            }

            return $enrollment;
        });

        $this->notifier->enrollmentCreated($enrollment);

        return $enrollment;
    }

    private function enrol(CoursePayment $payment): ?CourseEnrollment
    {
        $course = $payment->course;
        $student = $payment->user;

        if ($course === null || $student === null) {
            return null;
        }

        return $this->approvedEnrollment($course, $student, (float) $payment->amount, $payment->course_promo_code_id);
    }

    /**
     * The student's one enrolment row (a waiting manual request or an old one is reused), approved.
     */
    private function approvedEnrollment(Course $course, User $student, float $paid, ?int $promoCodeId): CourseEnrollment
    {
        $enrollment = $course->enrollments()->whereBelongsTo($student)->first() ?? new CourseEnrollment;

        $enrollment->forceFill([
            'course_id' => $course->getKey(),
            'user_id' => $student->getKey(),
            'status' => EnrollmentStatus::Approved,
            'fee_paid' => $paid,
            'currency' => $course->currency,
            'course_promo_code_id' => $promoCodeId,
            'amount_due' => null,
            'payment_reference' => $paid > 0 ? 'Paid by card' : $enrollment->payment_reference,
            'note' => null,
            'approved_at' => now(),
            'approved_by' => null,
        ])->save();

        return $enrollment;
    }
}
