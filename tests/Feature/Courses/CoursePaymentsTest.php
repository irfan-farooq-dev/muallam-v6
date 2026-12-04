<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\EnrollmentStatus;
use App\Enums\Course\PaymentStatus;
use App\Enums\NotificationKind;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CoursePayment;
use App\Models\Course\CoursePromoCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CoursePaymentsTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.stripe.secret' => 'sk_test_123',
            'services.stripe.webhook_secret' => 'whsec_test',
            'muallam.course_commission_percent' => 20,
        ]);
        $this->course = Course::factory()->enrolling()->paid(5000)->create(['title' => 'Cloud course']);
        $this->student = User::factory()->create(['name' => 'Ali Raza', 'email' => 'ali@example.test']);
    }

    private function fakeStripe(array $session = []): void
    {
        Http::fake([
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_abc', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_abc']),
            'api.stripe.com/v1/checkout/sessions/*' => Http::response([
                'id' => 'cs_test_abc', 'payment_status' => 'paid', 'amount_total' => 400000, 'currency' => 'pkr', 'payment_intent' => 'pi_123', ...$session,
            ]),
        ]);
    }

    private function promo(array $attributes = []): CoursePromoCode
    {
        return CoursePromoCode::factory()->for($this->course)->create(['code' => 'LAUNCH20', ...$attributes]);
    }

    public function test_paying_by_card_opens_stripe_with_the_discounted_price(): void
    {
        $this->fakeStripe();
        $this->promo();

        $this->actingAs($this->student)->post(route('courses.checkout', $this->course), ['promo_code' => 'launch20'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_abc');

        $payment = CoursePayment::sole();
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame('cs_test_abc', $payment->provider_session_id);
        $this->assertSame(['5000.00', '1000.00', '4000.00'], [$payment->list_amount, $payment->discount_amount, $payment->amount]);
        $this->assertSame(['800.00', '3200.00'], [$payment->platform_fee, $payment->instructor_amount]);
        $this->assertSame('LAUNCH20', $payment->promo_code);
        $this->assertTrue($payment->instructor->is($this->course->instructor));

        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
            && $request['line_items'][0]['price_data']['unit_amount'] === 400000
            && $request['line_items'][0]['price_data']['currency'] === 'pkr'
            && $request['customer_email'] === 'ali@example.test'
            && $request->hasHeader('Authorization', 'Bearer sk_test_123'));
    }

    public function test_returning_from_stripe_enrols_the_student_once(): void
    {
        $this->fakeStripe();
        $promo = $this->promo();
        $this->actingAs($this->student)->post(route('courses.checkout', $this->course), ['promo_code' => 'LAUNCH20']);

        $this->actingAs($this->student)->get(route('courses.checkout.success', [$this->course, 'session_id' => 'cs_test_abc']))
            ->assertRedirect(route('classroom.show', $this->course))
            ->assertSessionHas('success');
        $this->actingAs($this->student)->get(route('courses.checkout.success', [$this->course, 'session_id' => 'cs_test_abc']));

        $payment = CoursePayment::sole();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame('pi_123', $payment->provider_payment_id);
        $enrollment = CourseEnrollment::sole();
        $this->assertSame(EnrollmentStatus::Approved, $enrollment->status);
        $this->assertSame('4000.00', $enrollment->fee_paid);
        $this->assertTrue($payment->enrollment->is($enrollment));
        $this->assertSame(1, $promo->fresh()->used_count);
        $this->assertSame(NotificationKind::StudentEnrolled->value, $this->course->instructor->notifications()->sole()->data['kind']);
    }

    public function test_a_session_for_another_amount_does_not_enrol(): void
    {
        $this->fakeStripe(['amount_total' => 100]);
        $this->actingAs($this->student)->post(route('courses.checkout', $this->course));

        $this->actingAs($this->student)->get(route('courses.checkout.success', [$this->course, 'session_id' => 'cs_test_abc']))
            ->assertRedirect(route('courses.show', $this->course));

        $this->assertSame(PaymentStatus::Pending, CoursePayment::sole()->status);
        $this->assertFalse($this->course->isEnrolledBy($this->student));
    }

    public function test_someone_else_cannot_use_a_session_id(): void
    {
        $this->fakeStripe();
        $this->actingAs($this->student)->post(route('courses.checkout', $this->course));

        $this->actingAs(User::factory()->create())->get(route('courses.checkout.success', [$this->course, 'session_id' => 'cs_test_abc']))->assertNotFound();
    }

    public function test_the_webhook_confirms_payments_with_a_valid_signature_only(): void
    {
        $this->fakeStripe();
        $this->actingAs($this->student)->post(route('courses.checkout', $this->course), ['promo_code' => '']);
        CoursePayment::sole()->forceFill(['amount' => 4000])->save();
        $payload = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_test_abc', 'payment_status' => 'paid', 'amount_total' => 400000, 'currency' => 'pkr', 'payment_intent' => 'pi_9',
        ]]]);
        $timestamp = time();

        $this->call('POST', route('stripe.webhook'), [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1=wrong"], $payload)->assertStatus(400);
        $this->assertFalse($this->course->isEnrolledBy($this->student));

        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');
        $this->call('POST', route('stripe.webhook'), [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}"], $payload)->assertOk();

        $this->assertTrue($this->course->isEnrolledBy($this->student));
        $this->assertSame('pi_9', CoursePayment::sole()->provider_payment_id);
    }

    public function test_an_expired_checkout_is_marked_as_not_completed(): void
    {
        $payment = CoursePayment::factory()->create(['course_id' => $this->course->id, 'provider_session_id' => 'cs_test_old']);
        $payload = json_encode(['type' => 'checkout.session.expired', 'data' => ['object' => ['id' => 'cs_test_old']]]);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

        $this->call('POST', route('stripe.webhook'), [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}"], $payload)->assertOk();

        $this->assertSame(PaymentStatus::Expired, $payment->fresh()->status);
    }

    public function test_a_full_discount_enrols_without_stripe(): void
    {
        Http::fake();
        $this->promo(['discount_value' => 100, 'max_uses' => 1]);

        $this->actingAs($this->student)->post(route('courses.checkout', $this->course), ['promo_code' => 'LAUNCH20'])
            ->assertRedirect(route('classroom.show', $this->course));

        $this->assertTrue($this->course->isEnrolledBy($this->student));
        $this->assertSame('0.00', CourseEnrollment::sole()->fee_paid);
        Http::assertNothingSent();

        $this->actingAs(User::factory()->create())->post(route('courses.checkout', $this->course), ['promo_code' => 'LAUNCH20'])
            ->assertSessionHasErrors(['promo_code' => 'This promo code has been used up.']);
    }

    public function test_a_student_waiting_on_a_manual_request_can_pay_by_card_instead(): void
    {
        $this->fakeStripe(['amount_total' => 500000]);
        CourseEnrollment::factory()->for($this->course)->for($this->student)->create(['payment_reference' => 'TXN-1']);

        $this->actingAs($this->student)->get(route('courses.show', $this->course))->assertSee('Rather pay by card?');
        $this->actingAs($this->student)->post(route('courses.checkout', $this->course))->assertRedirect();
        $this->actingAs($this->student)->get(route('courses.checkout.success', [$this->course, 'session_id' => 'cs_test_abc']));

        $this->assertSame(1, CourseEnrollment::count());
        $this->assertSame(EnrollmentStatus::Approved, CourseEnrollment::sole()->status);
    }

    public function test_without_stripe_the_course_page_only_offers_the_manual_request(): void
    {
        config(['services.stripe.secret' => null]);

        $this->actingAs($this->student)->get(route('courses.show', $this->course))
            ->assertSee('Request to join')
            ->assertDontSee('by card');
        $this->actingAs($this->student)->post(route('courses.checkout', $this->course))->assertSessionHas('error');
        $this->assertSame(0, CoursePayment::count());
    }

    public function test_a_stripe_error_is_shown_and_the_payment_marked_failed(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['error' => ['message' => 'Amount must be at least Rs 140.']], 400)]);

        $this->actingAs($this->student)->post(route('courses.checkout', $this->course))
            ->assertSessionHas('error', 'The payment page could not be opened: Amount must be at least Rs 140.');

        $this->assertSame(PaymentStatus::Failed, CoursePayment::sole()->status);
    }

    public function test_admins_see_payments_and_record_payouts(): void
    {
        $admin = User::factory()->admin()->create();
        CoursePayment::factory()->paid()->count(2)->create([
            'course_id' => $this->course->id, 'instructor_id' => $this->course->instructor_id, 'course_title' => 'Cloud course', 'instructor_amount' => 4000,
        ]);

        $this->actingAs($this->student)->get(route('admin.payments.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee('Cloud course')
            ->assertSee('PKR 8,000');

        $this->actingAs($admin)->post(route('admin.payments.payout', $this->course->instructor), ['currency' => 'PKR'])->assertSessionHas('success');

        $this->assertSame(2, CoursePayment::whereNotNull('paid_out_at')->count());
    }
}
