<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Enums\NotificationKind;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EnrollmentTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->student = User::factory()->create(['name' => 'Ali Raza']);
    }

    public function test_the_course_page_offers_the_right_button(): void
    {
        $course = Course::factory()->enrolling()->create();

        $this->get(route('courses.show', $course))->assertSee('Sign in to enrol');
        $this->actingAs($this->student)->get(route('courses.show', $course))->assertSee('Enrol for free');
        $this->actingAs($course->instructor)->get(route('courses.show', $course))->assertSee('Open the classroom')->assertDontSee('Enrol for free');

        $paid = Course::factory()->enrolling()->paid(5000)->create();
        $this->actingAs($this->student)->get(route('courses.show', $paid))->assertSee('Request to join')->assertSee('Pay PKR 5,000');
    }

    public function test_joining_a_free_course_enrols_at_once_and_tells_the_instructor(): void
    {
        $course = Course::factory()->enrolling()->create(['title' => 'SQL basics course']);

        $this->actingAs($this->student)->post(route('courses.enroll', $course))
            ->assertRedirect(route('classroom.show', $course))
            ->assertSessionHas('success', "You're enrolled in “SQL basics course”. Welcome to the class!");

        $enrollment = CourseEnrollment::sole();
        $this->assertSame(EnrollmentStatus::Approved, $enrollment->status);
        $this->assertNotNull($enrollment->approved_at);
        $this->assertTrue($course->isEnrolledBy($this->student));

        $notification = $course->instructor->notifications()->sole();
        $this->assertSame(NotificationKind::StudentEnrolled->value, $notification->data['kind']);
        $this->assertSame('Ali Raza enrolled in your course “SQL basics course”', $notification->data['message']);

        $this->actingAs($this->student)->get(route('courses.show', $course))->assertSee("You're enrolled", false)->assertSee('Go to the classroom');
    }

    public function test_asking_to_join_a_paid_course_waits_with_the_payment_details(): void
    {
        $course = Course::factory()->enrolling()->paid(20, 'USD')->create(['title' => 'Cloud course']);

        $this->actingAs($this->student)->post(route('courses.enroll', $course), [
            'payment_reference' => 'TXN-55821', 'payment_proof' => UploadedFile::fake()->image('receipt.jpg'),
        ])->assertRedirect(route('courses.show', $course));

        $enrollment = CourseEnrollment::sole();
        $this->assertSame(EnrollmentStatus::Pending, $enrollment->status);
        $this->assertSame('TXN-55821', $enrollment->payment_reference);
        $this->assertSame('USD', $enrollment->currency);
        Storage::disk('local')->assertExists($enrollment->payment_proof_path);
        $this->assertFalse($course->isEnrolledBy($this->student));

        $notification = $course->instructor->notifications()->sole();
        $this->assertSame('Ali Raza asked to join your course “Cloud course”', $notification->data['message']);
        $this->assertSame('Payment reference: TXN-55821', $notification->data['excerpt']);

        $this->actingAs($this->student)->get(route('courses.show', $course))->assertSee('Your request was sent.');
    }

    public function test_payment_instructions_are_shown_to_signed_in_members_only(): void
    {
        $course = Course::factory()->enrolling()->paid(5000)->create(['payment_instructions' => 'JazzCash 0300-1234567']);

        $this->get(route('courses.show', $course))->assertOk()->assertDontSee('JazzCash 0300-1234567');
        $this->actingAs($this->student)->get(route('courses.show', $course))->assertSee('How to pay PKR 5,000')->assertSee('JazzCash 0300-1234567');

        $this->actingAs($this->student)->post(route('courses.enroll', $course), ['payment_reference' => 'TXN-1']);
        $this->actingAs($this->student)->get(route('courses.show', $course))->assertSee('Your request was sent.')->assertSee('JazzCash 0300-1234567');
    }

    public function test_receipts_must_be_images_or_pdfs(): void
    {
        $course = Course::factory()->enrolling()->paid()->create();

        $this->actingAs($this->student)->post(route('courses.enroll', $course), ['payment_proof' => UploadedFile::fake()->create('receipt.exe', 10)])
            ->assertSessionHasErrors(['payment_proof' => 'Upload the receipt as a JPG, PNG, WebP image or a PDF.']);
    }

    public function test_members_cannot_join_twice_their_own_course_a_full_course_or_one_not_enrolling(): void
    {
        $course = Course::factory()->enrolling()->create(['max_students' => 1]);
        CourseEnrollment::factory()->for($course)->for($this->student)->approved()->create();

        $this->actingAs($this->student)->post(route('courses.enroll', $course))->assertForbidden();
        $this->actingAs($course->instructor)->post(route('courses.enroll', $course))->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('courses.enroll', $course))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('courses.show', $course))->assertSee('The course is full');

        $started = Course::factory()->create(['status' => CourseStatus::InProgress]);
        $this->actingAs($this->student)->post(route('courses.enroll', $started))->assertForbidden();
        auth()->logout();
        $this->post(route('courses.enroll', $course))->assertRedirect(route('login'));
    }

    public function test_a_student_can_leave_or_withdraw_and_later_ask_again(): void
    {
        $course = Course::factory()->enrolling()->paid()->create(['title' => 'Arabic course']);
        $this->actingAs($this->student)->post(route('courses.enroll', $course), ['payment_reference' => 'first']);

        $this->actingAs($this->student)->delete(route('courses.leave', $course))
            ->assertRedirect(route('learning.index'))
            ->assertSessionHas('success', 'Your request to join “Arabic course” was withdrawn.');
        $this->assertSame(EnrollmentStatus::Dropped, CourseEnrollment::sole()->status);

        $this->actingAs($this->student)->post(route('courses.enroll', $course), ['payment_reference' => 'second'])->assertRedirect();
        $enrollment = CourseEnrollment::sole();
        $this->assertSame(EnrollmentStatus::Pending, $enrollment->status);
        $this->assertSame('second', $enrollment->payment_reference);

        $this->actingAs(User::factory()->create())->delete(route('courses.leave', $course))->assertForbidden();
    }
}
