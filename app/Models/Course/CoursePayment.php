<?php

namespace App\Models\Course;

use App\Enums\Course\PaymentStatus;
use App\Models\User;
use Database\Factories\Course\CoursePaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A card payment for a course through Stripe Checkout, paid into Muallam's account. The instructor's share
 * (the amount less Muallam's commission) is paid out by hand; paid_out_at records when.
 * Every column is set by the site, never from a form, so nothing is mass assignable.
 */
class CoursePayment extends Model
{
    /** @use HasFactory<CoursePaymentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'list_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'commission_percent' => 'decimal:2',
            'platform_fee' => 'decimal:2',
            'instructor_amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'paid_out_at' => 'datetime',
        ];
    }

    public function amountLabel(string $column = 'amount'): string
    {
        $value = (float) $this->{$column};

        return $this->currency.' '.number_format($value, floor($value) === $value ? 0 : 2);
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    /**
     * @return BelongsTo<CourseEnrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id');
    }

    /**
     * @return BelongsTo<CoursePromoCode, $this>
     */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(CoursePromoCode::class, 'course_promo_code_id');
    }
}
