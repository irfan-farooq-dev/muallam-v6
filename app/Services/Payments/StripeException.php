<?php

namespace App\Services\Payments;

use RuntimeException;

/**
 * A Stripe request that failed; the message is safe to show to the student.
 */
class StripeException extends RuntimeException {}
