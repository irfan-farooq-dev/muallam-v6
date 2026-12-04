<?php

namespace App\Models\Course;

use App\Enums\Course\PromoDiscountType;
use Database\Factories\Course\CoursePromoCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A discount code for one paid course. Codes are stored in upper case and matched without regard to case.
 * A public code is a sale: it is applied for every visitor without typing it.
 */
#[Fillable(['code', 'discount_type', 'discount_value', 'max_uses', 'is_public', 'is_active', 'starts_at', 'expires_at'])]
class CoursePromoCode extends Model
{
    /** @use HasFactory<CoursePromoCodeFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_type' => PromoDiscountType::class,
            'discount_value' => 'decimal:2',
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public static function normalize(?string $code): string
    {
        return Str::upper((string) preg_replace('/\s+/', '', (string) $code));
    }

    /**
     * Codes a student can use right now: switched on, started, not expired, uses left.
     *
     * @param  Builder<CoursePromoCode>  $query
     */
    #[Scope]
    protected function usable(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $starts) => $starts->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $expires) => $expires->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(fn (Builder $uses) => $uses->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses'));
    }

    /**
     * Why the code can't be used now, in plain words, or null when it can.
     */
    public function unusableReason(): ?string
    {
        return match (true) {
            ! $this->is_active => 'This promo code is switched off.',
            $this->starts_at?->isFuture() ?? false => 'This promo code is not active yet.',
            $this->expires_at?->isPast() ?? false => 'This promo code has expired.',
            $this->max_uses !== null && $this->used_count >= $this->max_uses => 'This promo code has been used up.',
            default => null,
        };
    }

    /**
     * The amount taken off a fee, never more than the fee.
     */
    public function discountOn(float $fee): float
    {
        $discount = $this->discount_type === PromoDiscountType::Percent
            ? round($fee * (float) $this->discount_value / 100, 2)
            : (float) $this->discount_value;

        return min($fee, max(0.0, $discount));
    }

    /**
     * "30% off" or "PKR 1,000 off".
     */
    public function discountLabel(string $currency): string
    {
        $value = (float) $this->discount_value;
        $number = number_format($value, floor($value) === $value ? 0 : 2);

        return $this->discount_type === PromoDiscountType::Percent ? "{$number}% off" : "{$currency} {$number} off";
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
