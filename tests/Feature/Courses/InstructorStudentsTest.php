<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstructorStudentsTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->enrolling()->paid(5000)->create(['title' => 'Databases course', 'min_students' => 2, 'max_students' => 3]);
    }

    private function request(string $name = 'Ali Raza', array $attributes = []): CourseEnrollment
    {
        return CourseEnrollment::factory()->for($this->course)->for(User::factory()->create(['name' => $name]))->create($attributes);
    }

    public function test_the_students_page_lists_requests_enrolled_students_and_the_rest(): void
    {
        $this->request('Ali Raza', ['payment_reference' => 'TXN-1']);
        CourseEnrollment::factory()->for($this->course)->for(User::factory()->create(['name' => 'Sara Khan']))->approved()->create();
        CourseEnrollment::factory()->for($this->course)->for(User::factory()->create(['name' => 'Old Student']))->create(['status' => EnrollmentStatus::Dropped]);

        $this->actingAs($this->course->instructor)->get(route('instructor.courses.students', $this->course))
            ->assertOk()
            ->assertSeeInOrder(['1 student enrolled', 'Waiting for approval', 'Ali Raza', 'TXN-1', 'Enrolled students', 'Sara Khan', 'Left, turned down or cancelled', 'Old Student']);

        $this->actingAs(User::factory()->create())->get(route('instructor.courses.students', $this->course))->assertForbidden();
    }

    public function test_approving_records_the_fee_and_tells_the_student(): void
    {
        $enrollment = $this->request();

        $this->actingAs($this->course->instructor)->post(route('instructor.courses.students.approve', [$this->course, $enrollment]))
            ->assertSessionHas('success', 'Ali Raza is now enrolled.');

        $enrollment->refresh();
        $this->assertSame(EnrollmentStatus::Approved, $enrollment->status);
        $this->assertSame('5000.00', $enrollment->fee_paid);
        $this->assertSame('PKR', $enrollment->currency);
        $this->assertTrue($enrollment->approvedBy->is($this->course->instructor));
        $this->assertSame('You\'re enrolled in “Databases course”', $enrollment->user->notifications()->sole()->data['message']);

        $this->actingAs($this->course->instructor)->post(route('instructor.courses.students.approve', [$this->course, $enrollment]))->assertStatus(409);
    }

    public function test_turning_down_keeps_the_note_and_tells_the_student(): void
    {
        $enrollment = $this->request();

        $this->actingAs($this->course->instructor)->post(route('instructor.courses.students.reject', [$this->course, $enrollment]), ['note' => 'Payment not received.']);

        $enrollment->refresh();
        $this->assertSame(EnrollmentStatus::Rejected, $enrollment->status);
        $notification = $enrollment->user->notifications()->sole();
        $this->assertSame('Your request to join “Databases course” was not accepted', $notification->data['message']);
        $this->assertSame('Payment not received.', $notification->data['excerpt']);
    }

    public function test_a_full_course_cannot_take_more_students(): void
    {
        CourseEnrollment::factory()->count(3)->for($this->course)->approved()->create();
        $enrollment = $this->request();

        $this->actingAs($this->course->instructor)->post(route('instructor.courses.students.approve', [$this->course, $enrollment]))
            ->assertSessionHas('error', 'The course is full. Raise the maximum number of students first.');
        $this->assertSame(EnrollmentStatus::Pending, $enrollment->fresh()->status);
    }

    public function test_the_receipt_is_only_for_the_instructor_and_admins(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('courses/1/payments/receipt.jpg', 'IMG');
        $enrollment = $this->request('Ali Raza', ['payment_proof_path' => 'courses/1/payments/receipt.jpg']);
        $url = route('instructor.courses.students.proof', [$this->course, $enrollment]);

        $this->actingAs($this->course->instructor)->get($url)->assertOk()->assertDownload('ali-raza-receipt.jpg');
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();
        $this->actingAs($enrollment->user)->get($url)->assertForbidden();
    }

    public function test_classes_start_only_with_enough_students_and_the_students_are_told(): void
    {
        $first = CourseEnrollment::factory()->for($this->course)->approved()->create();

        $this->actingAs($this->course->instructor)->post(route('instructor.courses.start', $this->course))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'once 2 students are enrolled (1 so far)'));
        $this->assertSame(CourseStatus::Enrolling, $this->course->fresh()->status);

        CourseEnrollment::factory()->for($this->course)->approved()->create();
        $this->actingAs($this->course->instructor)->post(route('instructor.courses.start', $this->course));

        $this->assertSame(CourseStatus::InProgress, $this->course->fresh()->status);
        $this->assertSame('Classes have started in “Databases course”', $first->user->notifications()->sole()->data['message']);

        $this->actingAs($this->course->instructor)->post(route('instructor.courses.complete', $this->course));
        $this->assertSame(CourseStatus::Completed, $this->course->fresh()->status);
    }

    public function test_cancelling_needs_a_reason_and_cancels_every_place_and_request(): void
    {
        $approved = CourseEnrollment::factory()->for($this->course)->approved()->create();
        $waiting = $this->request();
        $left = CourseEnrollment::factory()->for($this->course)->create(['status' => EnrollmentStatus::Dropped]);

        $this->actingAs($this->course->instructor)->post(route('instructor.courses.cancel', $this->course), ['reason' => ''])
            ->assertSessionHasErrors(['reason' => 'Tell your students why the course is cancelled.']);

        $this->actingAs($this->course->instructor)->post(route('instructor.courses.cancel', $this->course), ['reason' => 'Not enough students this time; refunds this week.']);

        $this->assertSame(CourseStatus::Cancelled, $this->course->fresh()->status);
        $this->assertSame(EnrollmentStatus::Cancelled, $approved->fresh()->status);
        $this->assertSame(EnrollmentStatus::Cancelled, $waiting->fresh()->status);
        $this->assertSame(EnrollmentStatus::Dropped, $left->fresh()->status);
        foreach ([$approved, $waiting] as $enrollment) {
            $notification = $enrollment->user->notifications()->sole();
            $this->assertSame('“Databases course” was cancelled', $notification->data['message']);
            $this->assertSame('Not enough students this time; refunds this week.', $notification->data['excerpt']);
        }
        $this->assertSame(0, $left->user->notifications()->count());
    }

    public function test_moving_the_start_date_of_a_listed_course_tells_its_students(): void
    {
        $approved = CourseEnrollment::factory()->for($this->course)->approved()->create();
        $newDate = now()->addMonths(2)->startOfDay();

        $this->actingAs($this->course->instructor)->put(route('instructor.courses.update', $this->course), [
            'title' => $this->course->title, 'course_category_id' => $this->course->course_category_id, 'summary' => 'Summary',
            'description' => 'Description', 'is_free' => '0', 'fee_amount' => '5000', 'currency' => 'PKR',
            'min_students' => 2, 'max_students' => 3, 'start_date' => $newDate->toDateString(), 'action' => 'save',
        ])->assertSessionHasNoErrors();

        $this->assertSame("“Databases course” now starts on {$newDate->format('j M Y')}", $approved->user->notifications()->sole()->data['message']);
    }

    public function test_enrolled_students_can_be_sorted_by_email_or_newest(): void
    {
        foreach ([['Ali', 'bitf23m020', 3], ['Maha', 'bitf23m003', 1], ['Zara', 'BITF23M001', 2]] as [$name, $email, $daysAgo]) {
            CourseEnrollment::factory()->for($this->course)->for(User::factory()->create(['name' => $name.' Student', 'email' => $email.'@pucit.edu.pk']))
                ->approved()->create(['approved_at' => now()->subDays($daysAgo)]);
        }

        $list = fn (array $query) => $this->actingAs($this->course->instructor)->get(route('instructor.courses.students', [$this->course, ...$query]))->assertOk();

        $list([])->assertSeeInOrder(['Ali Student', 'Maha Student', 'Zara Student']);
        $list(['sort' => 'email'])->assertSeeInOrder(['Zara Student', 'Maha Student', 'Ali Student']);
        $list(['sort' => 'newest'])->assertSeeInOrder(['Maha Student', 'Zara Student', 'Ali Student']);
        $list(['sort' => 'password'])->assertSeeInOrder(['Ali Student', 'Maha Student', 'Zara Student']);
    }
}
