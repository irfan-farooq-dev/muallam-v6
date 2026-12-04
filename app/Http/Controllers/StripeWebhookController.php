<?php

namespace App\Http\Controllers;

use App\Services\Course\CoursePayments;
use App\Services\Payments\StripeCheckout;
use App\Services\Payments\StripeException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Stripe's calls to the site (Dashboard > Developers > Webhooks, endpoint /stripe/webhook) for the events
 * checkout.session.completed, checkout.session.async_payment_succeeded and checkout.session.expired.
 * The signature is checked with STRIPE_WEBHOOK_SECRET; the route has no CSRF check.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripeCheckout $stripe, CoursePayments $payments): Response
    {
        try {
            $event = $stripe->verifyWebhook($request->getContent(), $request->header('Stripe-Signature'));
        } catch (StripeException) {
            return response('Invalid signature', 400);
        }

        $session = (array) ($event['data']['object'] ?? []);

        match ($event['type'] ?? null) {
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => $payments->fulfil($session),
            'checkout.session.expired' => $payments->expire($session),
            default => null,
        };

        return response('OK');
    }
}
