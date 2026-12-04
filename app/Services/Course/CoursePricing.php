<?php

namespace App\Services\Course;

use App\Models\Course\Course;
use App\Models\Course\CoursePromoCode;

/**
 * What a student pays for a course: the fee, less a promo code they typed or the course's public sale code
 * (whichever takes more off).
 */
class CoursePricing
{
    /**
     * @return array{list: float, discount: float, total: float, currency: string, promo: CoursePromoCode|null, error: string|null}
     */
    public function quote(Course $course, ?string $code = null): array
    {
        $list = $course->is_free ? 0.0 : (float) $course->fee_amount;
        $typed = null;
        $error = null;

        if (! $course->is_free && CoursePromoCode::normalize($code) !== '') {
            $typed = $course->promoCodes()->where('code', CoursePromoCode::normalize($code))->first();
            $error = $typed === null ? 'That promo code is not valid for this course.' : $typed->unusableReason();
            $typed = $error === null ? $typed : null;
        }

        $promo = collect([$typed, $course->is_free ? null : $this->publicPromo($course)])
            ->filter()
            ->sortByDesc(fn (CoursePromoCode $candidate): float => $candidate->discountOn($list))
            ->first();
        $discount = $promo?->discountOn($list) ?? 0.0;

        return [
            'list' => $list,
            'discount' => $discount,
            'total' => round(max(0.0, $list - $discount), 2),
            'currency' => (string) $course->currency,
            'promo' => $promo,
            'error' => $error,
        ];
    }

    /**
     * The best sale running now (a public promo code), if any.
     */
    public function publicPromo(Course $course): ?CoursePromoCode
    {
        $list = (float) $course->fee_amount;

        return $course->promoCodes()->usable()->where('is_public', true)->get()
            ->sortByDesc(fn (CoursePromoCode $promo): float => $promo->discountOn($list))
            ->first();
    }

    public static function format(float $amount, string $currency): string
    {
        return $currency.' '.number_format($amount, floor($amount) === $amount ? 0 : 2);
    }
}
