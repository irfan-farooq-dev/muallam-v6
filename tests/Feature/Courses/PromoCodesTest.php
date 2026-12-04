<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\EnrollmentStatus;
use App\Enums\Course\PromoDiscountType;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CoursePromoCode;
use App\Models\User;
use App\Services\Course\CoursePricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromoCodesTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->enrolling()->paid(5000)->create(['payment_instructions' => 'JazzCash 0300-1234567']);
    }

    public function test_the_instructor_creates_codes_for_a_paid_course(): void
    {
        $url = route('instructor.courses.promo-codes.store', $this->course);

        $this->actingAs($this->course->instructor)->get(route('instructor.courses.promo-codes.index', $this->course))->assertOk()->assertSee('New promo code');

        $this->actingAs($this->course->instructor)->post($url, [
            'code' => ' early bird ', 'discount_type' => 'percent', 'discount_value' => '30', 'max_uses' => '20',
            'expires_at' => '2030-01-31T23:59', 'timezone' => 'Asia/Karachi',
        ])->assertRedirect(route('instructor.courses.promo-codes.index', $this->course));

        $promo = CoursePromoCode::sole();
        $this->assertSame('EARLYBIRD', $promo->code);
        $this->assertSame(PromoDiscountType::Percent, $promo->discount_type);
        $this->assertSame(20, $promo->max_uses);
        $this->assertSame('2030-01-31 18:59:00', $promo->expires_at->format('Y-m-d H:i:s'));

        $this->actingAs($this->course->instructor)->post($url, ['code' => 'EARLYBIRD', 'discount_type' => 'percent', 'discount_value' => '120'])
            ->assertSessionHasErrorsIn('promo', ['code' => 'This course already has that code.', 'discount_value' => 'A percentage can be at most 100.']);
        $this->actingAs($this->course->instructor)->post($url, ['code' => 'BIG', 'discount_type' => 'amount', 'discount_value' => '6000'])
            ->assertSessionHasErrorsIn('promo', ['discount_value' => "The discount can't be more than the course fee."]);

        $this->actingAs($this->course->instructor)->get(route('instructor.courses.promo-codes.index', $this->course))
            ->assertSee('EARLYBIRD')
            ->assertSee(route('courses.show', [$this->course, 'promo' => 'EARLYBIRD']), false);
    }

    public function test_only_the_instructor_manages_codes_and_free_courses_have_none(): void
    {
        $promo = CoursePromoCode::factory()->for($this->course)->create();

        $this->actingAs(User::factory()->create())->get(route('instructor.courses.promo-codes.index', $this->course))->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('instructor.courses.promo-codes.toggle', [$this->course, $promo]))->assertForbidden();

        $free = Course::factory()->enrolling()->create();
        $this->actingAs($free->instructor)->post(route('instructor.courses.promo-codes.store', $free), ['code' => 'FREE', 'discount_type' => 'percent', 'discount_value' => 10])
            ->assertForbidden();
    }

    public function test_used_codes_are_switched_off_instead_of_deleted(): void
    {
        $unused = CoursePromoCode::factory()->for($this->course)->create();
        $used = CoursePromoCode::factory()->for($this->course)->create(['used_count' => 3]);
        $instructor = $this->course->instructor;

        $this->actingAs($instructor)->delete(route('instructor.courses.promo-codes.destroy', [$this->course, $used]))->assertSessionHas('error');
        $this->actingAs($instructor)->delete(route('instructor.courses.promo-codes.destroy', [$this->course, $unused]))->assertSessionHas('success');
        $this->actingAs($instructor)->post(route('instructor.courses.promo-codes.toggle', [$this->course, $used]));

        $this->assertModelMissing($unused);
        $this->assertFalse($used->fresh()->is_active);
    }

    public function test_the_price_follows_codes_and_sales(): void
    {
        $pricing = app(CoursePricing::class);
        CoursePromoCode::factory()->for($this->course)->amountOff(1000)->create(['code' => 'THOUSAND']);
        CoursePromoCode::factory()->for($this->course)->create(['code' => 'OLD', 'expires_at' => now()->subDay()]);
        CoursePromoCode::factory()->for($this->course)->create(['code' => 'SOON', 'starts_at' => now()->addDay()]);
        CoursePromoCode::factory()->for($this->course)->create(['code' => 'OFF', 'is_active' => false]);

        $this->assertSame(4000.0, $pricing->quote($this->course, 'thousand')['total']);
        $this->assertSame('This promo code has expired.', $pricing->quote($this->course, 'OLD')['error']);
        $this->assertSame('This promo code is not active yet.', $pricing->quote($this->course, 'SOON')['error']);
        $this->assertSame('This promo code is switched off.', $pricing->quote($this->course, 'OFF')['error']);
        $this->assertSame('That promo code is not valid for this course.', $pricing->quote($this->course, 'NOPE')['error']);

        // A 10% sale applies to everyone; a bigger code still wins.
        CoursePromoCode::factory()->for($this->course)->create(['code' => 'SALE', 'discount_value' => 10, 'is_public' => true, 'expires_at' => now()->addWeek()]);
        $this->assertSame(4500.0, $pricing->quote($this->course)['total']);
        $this->assertSame(4000.0, $pricing->quote($this->course, 'THOUSAND')['total']);

        $this->get(route('courses.show', $this->course))->assertSee('PKR 4,500')->assertSee('10% off');
        $this->getJson(route('courses.promo', [$this->course, 'code' => 'THOUSAND']))
            ->assertOk()
            ->assertJson(['valid' => true, 'total' => 'PKR 4,000', 'message' => 'PKR 1,000 off applied.']);
        $this->getJson(route('courses.promo', [$this->course, 'code' => 'OLD']))->assertJson(['valid' => false, 'message' => 'This promo code has expired.']);
    }

    public function test_a_share_link_fills_in_the_code(): void
    {
        CoursePromoCode::factory()->for($this->course)->create(['code' => 'FRIENDS', 'discount_value' => 50]);

        $this->actingAs(User::factory()->create())->get(route('courses.show', [$this->course, 'promo' => 'friends']))
            ->assertSee('PKR 2,500')
            ->assertSee('50% off applied.');
    }

    public function test_a_manual_request_with_a_code_asks_for_less_and_approval_counts_the_use(): void
    {
        $promo = CoursePromoCode::factory()->for($this->course)->create(['code' => 'FRIENDS', 'discount_value' => 50]);
        $student = User::factory()->create();

        $this->actingAs($student)->post(route('courses.enroll', $this->course), ['promo_code' => 'FRIENDS', 'payment_reference' => 'TXN-7'])
            ->assertRedirect(route('courses.show', $this->course));

        $enrollment = CourseEnrollment::sole();
        $this->assertSame('2500.00', $enrollment->amount_due);
        $this->assertTrue($enrollment->promoCode->is($promo));
        $this->actingAs($student)->get(route('courses.show', $this->course))->assertSee('How to pay PKR 2,500');

        $this->actingAs($this->course->instructor)->post(route('instructor.courses.students.approve', [$this->course, $enrollment]));

        $this->assertSame(EnrollmentStatus::Approved, $enrollment->fresh()->status);
        $this->assertSame('2500.00', $enrollment->fresh()->fee_paid);
        $this->assertSame(1, $promo->fresh()->used_count);
    }
}
