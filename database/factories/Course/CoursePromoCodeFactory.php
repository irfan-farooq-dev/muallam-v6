<?php

namespace Database\Factories\Course;

use App\Enums\Course\PromoDiscountType;
use App\Models\Course\Course;
use App\Models\Course\CoursePromoCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CoursePromoCode>
 */
class CoursePromoCodeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory()->paid(),
            'code' => strtoupper(fake()->unique()->bothify('SAVE##??')),
            'discount_type' => PromoDiscountType::Percent,
            'discount_value' => 20,
            'max_uses' => null,
            'is_public' => false,
            'is_active' => true,
        ];
    }

    public function amountOff(float $amount): static
    {
        return $this->state(fn (): array => ['discount_type' => PromoDiscountType::Amount, 'discount_value' => $amount]);
    }
}
