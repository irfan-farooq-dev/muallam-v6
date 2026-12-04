<?php

namespace App\Services\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * The small part of Stripe's REST API the site uses: creating and reading Checkout Sessions, and checking webhook
 * signatures. Uses Laravel's HTTP client, so no Stripe SDK is needed.
 */
class StripeCheckout
{
    private const API = 'https://api.stripe.com/v1/';

    /**
     * How old a webhook may be (seconds) before it is refused, against replays.
     */
    private const WEBHOOK_TOLERANCE = 300;

    public function isConfigured(): bool
    {
        return filled(config('services.stripe.secret'));
    }

    /**
     * Opens a hosted Stripe payment page for one item.
     *
     * @param  array<string, string>  $metadata
     * @return array{id: string, url: string}
     *
     * @throws StripeException
     */
    public function createSession(string $name, float $amount, string $currency, string $customerEmail, string $successUrl, string $cancelUrl, string $reference, array $metadata = []): array
    {
        $session = $this->send('post', 'checkout/sessions', [
            'mode' => 'payment',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($currency),
                    'unit_amount' => self::minorUnits($amount),
                    'product_data' => ['name' => $name],
                ],
            ]],
            'customer_email' => $customerEmail,
            'client_reference_id' => $reference,
            'metadata' => $metadata,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ]);

        if (! is_string($session['id'] ?? null) || ! is_string($session['url'] ?? null)) {
            throw new StripeException('Stripe did not return a payment page.');
        }

        return ['id' => $session['id'], 'url' => $session['url']];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws StripeException
     */
    public function retrieveSession(string $sessionId): array
    {
        return $this->send('get', 'checkout/sessions/'.rawurlencode($sessionId));
    }

    /**
     * Checks the Stripe-Signature header (HMAC-SHA256 of "timestamp.payload") and returns the event.
     *
     * @return array<string, mixed>
     *
     * @throws StripeException
     */
    public function verifyWebhook(string $payload, ?string $signatureHeader): array
    {
        $secret = (string) config('services.stripe.webhook_secret');

        if ($secret === '' || $signatureHeader === null) {
            throw new StripeException('Webhook signature missing.');
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't') {
                $timestamp = (int) $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || abs(time() - $timestamp) > self::WEBHOOK_TOLERANCE) {
            throw new StripeException('Webhook timestamp is too old.');
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        if (! collect($signatures)->contains(fn (string $signature): bool => hash_equals($expected, $signature))) {
            throw new StripeException('Webhook signature does not match.');
        }

        $event = json_decode($payload, true);

        if (! is_array($event)) {
            throw new StripeException('Webhook body is not JSON.');
        }

        return $event;
    }

    /**
     * Stripe takes amounts in the smallest unit (cents, paisa). Every course currency has two decimals.
     */
    public static function minorUnits(float $amount): int
    {
        return (int) round($amount * 100);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws StripeException
     */
    private function send(string $method, string $path, array $data = []): array
    {
        if (! $this->isConfigured()) {
            throw new StripeException('Card payments are not set up.');
        }

        try {
            $response = $this->client()->{$method}(self::API.$path, $data);
        } catch (ConnectionException $exception) {
            throw new StripeException('Could not reach Stripe. Please try again.', previous: $exception);
        }

        if ($response->failed()) {
            throw new StripeException((string) ($response->json('error.message') ?? 'Stripe refused the request.'));
        }

        return (array) $response->json();
    }

    private function client(): PendingRequest
    {
        return Http::withToken((string) config('services.stripe.secret'))
            ->asForm()
            ->acceptJson()
            ->timeout(20);
    }
}
