<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\ChangeRequestStatus;
use App\Enums\Course\CourseDeliveryMode;
use App\Enums\Course\CourseStatus;
use App\Enums\NotificationKind;
use App\Models\Course\Course;
use App\Models\Course\CourseCategory;
use App\Models\Course\CourseChangeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CourseChangeRequestsTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->course = Course::factory()->enrolling()->create([
            'title' => 'Introduction to Databases', 'summary' => 'Tables and keys.', 'start_date' => now()->addMonth(), 'min_students' => 3,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function details(array $overrides = []): array
    {
        return array_merge([
            'delivery_mode' => $this->course->delivery_mode->value,
            'title' => $this->course->title,
            'code' => $this->course->code,
            'course_category_id' => $this->course->course_category_id,
            'summary' => $this->course->summary,
            'description' => $this->course->description,
            'is_free' => $this->course->is_free ? '1' : '0',
            'currency' => 'PKR',
            'reason' => 'The course now covers more than the title says.',
        ], $overrides);
    }

    public function test_an_approved_course_keeps_its_main_details_when_the_instructor_saves_the_form(): void
    {
        $instructor = $this->course->instructor;

        $this->actingAs($instructor)->get(route('instructor.courses.edit', $this->course))->assertSee('The main details are locked since the course was approved');
        $this->actingAs($instructor)->put(route('instructor.courses.update', $this->course), [
            'title' => 'Sneaky new title', 'summary' => 'Changed', 'is_free' => '0', 'fee_amount' => '999', 'currency' => 'USD',
            'delivery_mode' => 'self_paced', 'min_students' => '5', 'start_date' => $this->course->start_date->toDateString(), 'pass_mark' => '70',
        ])->assertSessionHasNoErrors();

        $course = $this->course->fresh();
        $this->assertSame(['Introduction to Databases', 'Tables and keys.', true, CourseDeliveryMode::InstructorLed], [$course->title, $course->summary, $course->is_free, $course->delivery_mode]);
        $this->assertSame([5, 70], [$course->min_students, $course->pass_mark], 'Other settings still save.');

        // Admins can still change them directly.
        $this->actingAs($this->admin)->put(route('instructor.courses.update', $this->course), [
            'title' => 'Introduction to Relational Databases', 'delivery_mode' => 'instructor_led', 'is_free' => '1', 'currency' => 'PKR', 'min_students' => '5',
            'start_date' => $this->course->start_date->toDateString(), 'pass_mark' => '70',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Introduction to Relational Databases', $this->course->fresh()->title);
    }

    public function test_drafts_are_not_locked(): void
    {
        $draft = Course::factory()->create(['title' => 'My first draft course']);

        $this->actingAs($draft->instructor)->put(route('instructor.courses.update', $draft), [
            'title' => 'My better draft course', 'delivery_mode' => 'instructor_led', 'is_free' => '1', 'currency' => 'PKR', 'min_students' => '1', 'pass_mark' => '60',
        ])->assertSessionHasNoErrors();

        $this->assertSame('My better draft course', $draft->fresh()->title);
        $this->actingAs($draft->instructor)->get(route('instructor.courses.changes', $draft))->assertNotFound();
    }

    public function test_the_instructor_asks_and_an_admin_applies_the_changes(): void
    {
        Storage::fake('public');
        $category = CourseCategory::factory()->create(['name' => 'Data Science']);
        $instructor = $this->course->instructor;

        $this->actingAs($instructor)->post(route('instructor.courses.changes.store', $this->course), $this->details())
            ->assertSessionHasErrors(['reason' => 'Nothing was changed. Edit the details you want to change, then send the request.']);
        $this->actingAs($instructor)->post(route('instructor.courses.changes.store', $this->course), $this->details(['title' => 'Databases and SQL', 'reason' => 'short']))
            ->assertSessionHasErrors('reason');

        $this->actingAs($instructor)->post(route('instructor.courses.changes.store', $this->course), $this->details([
            'title' => 'Databases and SQL', 'course_category_id' => $category->id, 'is_free' => '0', 'fee_amount' => '4000',
            'thumbnail' => UploadedFile::fake()->image('cover.jpg', 1200, 700),
        ]))->assertRedirect(route('instructor.courses.changes', $this->course));

        $changeRequest = CourseChangeRequest::sole();
        $this->assertSame(['title', 'course_category_id', 'is_free', 'fee_amount', 'thumbnail'], array_keys($changeRequest->changes));
        $this->assertSame('Introduction to Databases', $changeRequest->previous['title']);
        Storage::disk('public')->assertExists($changeRequest->changes['thumbnail']);
        $this->assertSame('Introduction to Databases', $this->course->fresh()->title, 'The live course keeps its details meanwhile.');
        $this->assertSame(NotificationKind::CourseChangeRequested->value, $this->admin->notifications()->sole()->data['kind']);

        $this->actingAs($this->admin)->get(route('admin.course-changes.index'))
            ->assertOk()->assertSee('Databases and SQL')->assertSee('Data Science')->assertSee('The course now covers more than the title says.');

        $this->actingAs($this->admin)->post(route('admin.course-changes.approve', $changeRequest))->assertRedirect(route('admin.course-changes.index'));

        $course = $this->course->fresh();
        $this->assertSame(['Databases and SQL', $category->id, false, '4000.00'], [$course->title, $course->course_category_id, $course->is_free, $course->fee_amount]);
        $this->assertSame($changeRequest->changes['thumbnail'], $course->thumbnail);
        $this->assertSame(ChangeRequestStatus::Approved, $changeRequest->fresh()->status);
        $this->assertSame(NotificationKind::CourseChangeApproved->value, $instructor->notifications()->sole()->data['kind']);
    }

    public function test_asking_again_replaces_the_waiting_request_and_it_can_be_withdrawn(): void
    {
        $instructor = $this->course->instructor;

        $this->actingAs($instructor)->post(route('instructor.courses.changes.store', $this->course), $this->details(['title' => 'Databases one']));
        $this->actingAs($instructor)->post(route('instructor.courses.changes.store', $this->course), $this->details(['title' => 'Databases two']));

        $this->assertSame('Databases two', CourseChangeRequest::sole()->changes['title']);
        $this->actingAs($instructor)->get(route('instructor.courses.changes', $this->course))->assertSee('Waiting for an admin')->assertSee('Databases two');

        $this->actingAs($instructor)->delete(route('instructor.courses.changes.destroy', $this->course));
        $this->assertSame(ChangeRequestStatus::Withdrawn, CourseChangeRequest::sole()->status);
    }

    public function test_an_admin_turns_a_request_down_with_a_note(): void
    {
        Storage::fake('public');
        $instructor = $this->course->instructor;
        $this->actingAs($instructor)->post(route('instructor.courses.changes.store', $this->course), $this->details([
            'title' => 'Learn databases fast', 'thumbnail' => UploadedFile::fake()->image('cover.jpg', 1200, 700),
        ]));
        $changeRequest = CourseChangeRequest::sole();

        $this->actingAs($this->admin)->post(route('admin.course-changes.reject', $changeRequest), ['review_note' => ''])->assertSessionHasErrors('review_note');
        $this->actingAs($this->admin)->post(route('admin.course-changes.reject', $changeRequest), ['review_note' => 'Students enrolled under the current title.']);

        $this->assertSame(ChangeRequestStatus::Rejected, $changeRequest->fresh()->status);
        $this->assertSame('Introduction to Databases', $this->course->fresh()->title);
        Storage::disk('public')->assertMissing($changeRequest->changes['thumbnail']);
        $this->actingAs($instructor)->get(route('instructor.courses.changes', $this->course))->assertSee('Turned down')->assertSee('Students enrolled under the current title.');
        $this->actingAs($this->admin)->post(route('admin.course-changes.approve', $changeRequest))->assertStatus(409);
    }

    public function test_switching_to_self_paced_clears_the_class_settings(): void
    {
        $this->course->forceFill(['status' => CourseStatus::InProgress])->save();
        $this->actingAs($this->course->instructor)->post(route('instructor.courses.changes.store', $this->course), $this->details(['delivery_mode' => 'self_paced']));

        $this->actingAs($this->admin)->post(route('admin.course-changes.approve', CourseChangeRequest::sole()));

        $course = $this->course->fresh();
        $this->assertTrue($course->isSelfPaced());
        $this->assertSame([null, 1, CourseStatus::Enrolling], [$course->start_date, $course->min_students, $course->status]);
    }

    public function test_only_the_instructor_asks_and_only_admins_decide(): void
    {
        $changeRequest = CourseChangeRequest::factory()->for($this->course)->create();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->post(route('instructor.courses.changes.store', $this->course), $this->details(['title' => 'Hijacked title']))->assertForbidden();
        $this->actingAs($this->course->instructor)->post(route('admin.course-changes.approve', $changeRequest))->assertForbidden();
        $this->actingAs($this->course->instructor)->get(route('admin.course-changes.index'))->assertForbidden();
    }
}
