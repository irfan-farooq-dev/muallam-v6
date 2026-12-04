<?php

namespace Database\Factories\Course;

use App\Enums\Course\CourseDeliveryMode;
use App\Models\Course\CourseCertificate;
use App\Models\Course\CourseEnrollment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseCertificate>
 */
class CourseCertificateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fn (): string => CourseCertificate::newCode(),
            'course_enrollment_id' => CourseEnrollment::factory()->approved(),
            'course_id' => fn (array $attributes): int => CourseEnrollment::find($attributes['course_enrollment_id'])->course_id,
            'user_id' => fn (array $attributes): int => CourseEnrollment::find($attributes['course_enrollment_id'])->user_id,
            'student_name' => fake()->name(),
            'course_title' => fake()->sentence(3),
            'instructor_name' => fake()->name(),
            'delivery_mode' => CourseDeliveryMode::SelfPaced,
            'issued_at' => now(),
        ];
    }

    public function revoked(string $reason = 'Issued by mistake.'): static
    {
        return $this->state(fn (): array => ['revoked_at' => now(), 'revoked_reason' => $reason]);
    }
}
