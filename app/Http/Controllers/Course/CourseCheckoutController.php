<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Course\CheckoutRequest;
use App\Models\Course\Course;
use App\Models\Course\CoursePayment;
use App\Services\Course\CoursePayments;
use App\Services\Course\CoursePricing;
use App\Services\Payments\StripeCheckout;
use App\Services\Payments\StripeException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Buying a paid course by card: the promo code check on the course page, the hop to Stripe's payment page, and the
 * way back. The webhook (StripeWebhookController) also confirms payments, for students who close the tab early.
 */
class CourseCheckoutController extends Controller
{
    public function __construct(private CoursePricing $pricing, private CoursePayments $payments, private StripeCheckout $stripe) {}

    /**
     * The price with a promo code, for the course page (JSON).
     */
    public function quote(Request $request, Course $course): JsonResponse
    {
        abort_if($course->is_free || ! $course->isListed(), 404);

        $quote = $this->pricing->quote($course, (string) $request->query('code'));

        return response()->json([
            'valid' => $quote['error'] === null && $quote['promo'] !== null,
            'message' => $quote['error'] ?? ($quote['promo'] ? $quote['promo']->discountLabel($quote['currency']).' applied.' : null),
            'code' => $quote['promo']?->code,
            'list' => CoursePricing::format($quote['list'], $quote['currency']),
            'total' => CoursePricing::format($quote['total'], $quote['currency']),
            'is_discounted' => $quote['discount'] > 0,
            'is_free' => $quote['total'] <= 0,
        ]);
    }

    public function checkout(CheckoutRequest $request, Course $course): RedirectResponse
    {
        $quote = $this->pricing->quote($course, $request->validated('promo_code'));

        if ($quote['error'] !== null) {
            return back()->withInput()->withErrors(['promo_code' => $quote['error']]);
        }

        if ($quote['total'] <= 0) {
            $this->payments->enrolFree($course, $request->user(), $quote);

            return redirect()->route('classroom.show', $course)->with('success', "You're enrolled in “{$course->title}”. Welcome to the class!");
        }

        if (! $this->stripe->isConfigured()) {
            return back()->with('error', 'Card payments are not available right now. Please use the payment instructions instead.');
        }

        try {
            return redirect()->away($this->payments->startCheckout($course, $request->user(), $quote));
        } catch (StripeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The payment page could not be opened: '.$exception->getMessage());
        }
    }

    /**
     * Back from Stripe after paying. The session is read from Stripe, never trusted from the address bar.
     */
    public function success(Request $request, Course $course): RedirectResponse
    {
        $sessionId = (string) $request->query('session_id');
        $payment = CoursePayment::where('provider_session_id', $sessionId)->whereBelongsTo($request->user())->first();

        abort_if($payment === null || $payment->course_id !== $course->getKey(), 404);

        if ($payment->status !== PaymentStatus::Paid) {
            try {
                $payment = $this->payments->fulfil($this->stripe->retrieveSession($sessionId)) ?? $payment;
            } catch (StripeException $exception) {
                report($exception);
            }
        }

        return $payment->status === PaymentStatus::Paid
            ? redirect()->route('classroom.show', $course)->with('success', "Payment received. You're enrolled in “{$course->title}”. Welcome!")
            : redirect()->route('courses.show', $course)->with('info', "We're waiting for Stripe to confirm your payment. You'll be enrolled automatically; refresh this page in a minute.");
    }

    public function cancel(Course $course): RedirectResponse
    {
        return redirect()->route('courses.show', $course)->with('info', 'The payment was not completed. You can try again whenever you like.');
    }
}
