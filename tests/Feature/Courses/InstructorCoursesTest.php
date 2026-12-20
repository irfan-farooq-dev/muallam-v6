<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\CourseStatus;
use App\Enums\NotificationKind;
use App\Models\Course\Course;
use App\Models\Course\CourseCategory;
use App\Models\Course\CourseEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InstructorCoursesTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private CourseCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instructor = User::factory()->create(['name' => 'Sara Khan']);
        $this->category = CourseCategory::factory()->create(['name' => 'Databases', 'slug' => 'databases']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Introduction to Relational Databases',
            'code' => 'db-101',
            'course_category_id' => $this->category->id,
            'summary' => 'Tables, keys and SQL from the ground up.',
            'description' => "What you'll learn.\nWho it is for.",
            'is_free' => '1',
            'currency' => 'PKR',
            'min_students' => 3,
            'max_students' => 20,
            'start_date' => now()->addMonth()->toDateString(),
            'action' => 'save',
        ], $overrides);
    }

    public function test_guests_and_unverified_members_cannot_open_the_studio(): void
    {
        $this->get(route('instructor.courses.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())->get(route('instructor.courses.index'))->assertRedirect(route('verification.notice'));
    }

    public function test_a_member_saves_a_draft_course(): void
    {
        $this->actingAs($this->instructor)->get(route('instructor.courses.create'))
            ->assertOk()->assertSee('Course details')->assertSee('Databases')->assertSee('Save and send for review');

        $this->actingAs($this->instructor)->post(route('instructor.courses.store'), $this->input())
            ->assertRedirect(route('instructor.courses.edit', 'introduction-to-relational-databases'))
            ->assertSessionHas('success', 'Course saved as a draft.');

        $course = Course::sole();
        $this->assertTrue($course->instructor->is($this->instructor));
        $this->assertSame(CourseStatus::Draft, $course->status);
        $this->assertSame('DB-101', $course->code);
        $this->assertSame('0.00', $course->fee_amount);
        $this->assertSame(20, $course->max_students);
        $this->assertNull($course->approved_at);
    }

    public function test_a_paid_course_needs_a_fee_above_zero_in_a_listed_currency(): void
    {
        $this->actingAs($this->instructor)->post(route('instructor.courses.store'), $this->input(['is_free' => '0', 'fee_amount' => '', 'currency' => 'XYZ']))
            ->assertSessionHasErrors(['fee_amount' => 'Enter the fee, or make the course free.', 'currency' => 'Choose one of the listed currencies.']);

        $this->actingAs($this->instructor)->post(route('instructor.courses.store'), $this->input(['is_free' => '0', 'fee_amount' => '0']))
            ->assertSessionHasErrors('fee_amount');

        $this->actingAs($this->instructor)->post(route('instructor.courses.store'), $this->input(['is_free' => '0', 'fee_amount' => '49.5', 'currency' => 'usd']))
            ->assertSessionHasNoErrors();

        $course = Course::sole();
        $this->assertFalse($course->is_free);
        $this->assertSame('USD 49.50', $course->priceLabel());
    }

    public function test_paid_courses_keep_payment_instructions_and_need_them_before_review(): void
    {
        $this->actingAs($this->instructor)->post(route('instructor.courses.store'), $this->input([
            'is_free' => '0', 'fee_amount' => '5000', 'action' => 'submit',
        ]))->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'Explain how students pay (payment instructions).'));

        $course = Course::sole();
        $this->assertSame(CourseStatus::Draft, $course->status);

        $this->actingAs($this->instructor)->put(route('instructor.courses.update', $course), $this->input([
            'is_free' => '0', 'fee_amount' => '5000', 'payment_instructions' => "Meezan Bank, IBAN PK00 MEZN 0000.\nJazzCash 0300-0000000.", 'action' => 'submit',
        ]))->assertRedirect(route('instructor.courses.index'));

        $course->refresh();
        $this->assertSame(CourseStatus::PendingReview, $course->status);
        $this->assertStringContainsString('Meezan Bank', $course->payment_instructions);

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.courses.show', $course))->assertSee('How students pay')->assertSee('Meezan Bank');
    }

    public function test_a_free_course_drops_its_payment_instructions(): void
    {
        $this->actingAs($this->instructor)->post(route('instructor.courses.store'), $this->input(['is_free' => '1', 'payment_instructions' => 'Bank details']));

        $this->assertNull(Course::sole()->payment_instructions);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'short title' => [['title' => 'SQL'], 'title'],
            'start date over a year ago' => [['start_date' => '2020-01-01'], 'start_date'],
            'end before start' => [['end_date' => now()->addDays(3)->toDateString()], 'end_date'],
            'join code with symbols' => [['is_invite_only' => '1', 'join_code' => 'AB'], 'join_code'],
            'maximum below minimum' => [['min_students' => 10, 'max_students' => 5], 'max_students'],
            'no minimum' => [['min_students' => ''], 'min_students'],
            'hidden category' => [['course_category_id' => 'hidden'], 'course_category_id'],
            'code with symbols' => [['code' => 'DB#1!'], 'code'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_refused(array $overrides, string $field): void
    {
        if (($overrides['course_category_id'] ?? null) === 'hidden') {
            $overrides['course_category_id'] = CourseCategory::factory()->create(['is_active' => false])->id;
        }

        $this->actingAs($this->instructor)->post(route('instructor.courses.store'), $this->input($overrides))->assertSessionHasErrors($field);
        $this->assertDatabaseCount('courses', 0);
    }

    public function test_send_for_review_needs_category_summary_description_and_start_date(): void
    {
        $this->actingAs($this->instructor)->post(route('instructor.courses.store'), $this->input([
            'course_category_id' => '', 'summary' => '', 'action' => 'submit',
        ]))->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'Choose a category.') && str_contains($message, 'Write a short summary'));

        $course = Course::sole();
        $this->assertSame(CourseStatus::Draft, $course->status);

        $this->actingAs($this->instructor)->get(route('instructor.courses.edit', $course))
            ->assertSee('Before you can send it for review:')
            ->assertSee('Choose a category.');
    }

    public function test_sending_for_review_tells_the_admins(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($this->instructor)->post(route('instructor.courses.store'), $this->input(['action' => 'submit']))
            ->assertRedirect(route('instructor.courses.index'))
            ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'sent for review'));

        $course = Course::sole();
        $this->assertSame(CourseStatus::PendingReview, $course->status);

        $notification = $admin->notifications()->sole();
        $this->assertSame(NotificationKind::CourseSubmitted->value, $notification->data['kind']);
        $this->assertSame('Sara Khan sent the course “Introduction to Relational Databases” for review', $notification->data['message']);
        $this->assertSame('/admin/courses/'.$course->slug, $notification->data['url']);
    }

    public function test_a_draft_can_also_be_submitted_from_its_own_button(): void
    {
        $course = Course::factory()->for($this->instructor, 'instructor')->for($this->category, 'category')->create();

        $this->actingAs($this->instructor)->post(route('instructor.courses.submit', $course))->assertRedirect(route('instructor.courses.index'));

        $this->assertSame(CourseStatus::PendingReview, $course->fresh()->status);
        $this->actingAs($this->instructor)->post(route('instructor.courses.submit', $course))->assertForbidden();
    }

    public function test_cover_image_is_stored_as_webp_and_can_be_replaced_or_removed(): void
    {
        Storage::fake('public');

        $this->actingAs($this->instructor)->post(route('instructor.courses.store'), $this->input([
            'thumbnail' => UploadedFile::fake()->image('cover.jpg', 1600, 900),
        ]));
        $course = Course::sole();
        $first = $course->thumbnail;
        $this->assertStringEndsWith('.webp', $first);
        Storage::disk('public')->assertExists($first);

        $this->actingAs($this->instructor)->put(route('instructor.courses.update', $course), $this->input(['remove_thumbnail' => '1']));
        Storage::disk('public')->assertMissing($first);
        $this->assertNull($course->fresh()->thumbnail);
    }

    public function test_other_members_cannot_see_or_change_someone_elses_course(): void
    {
        $course = Course::factory()->for($this->instructor, 'instructor')->create();
        $other = User::factory()->create();

        $this->actingAs($other)->get(route('instructor.courses.edit', $course))->assertForbidden();
        $this->actingAs($other)->put(route('instructor.courses.update', $course), $this->input())->assertForbidden();
        $this->actingAs($other)->post(route('instructor.courses.submit', $course))->assertForbidden();
        $this->actingAs($other)->delete(route('instructor.courses.destroy', $course))->assertForbidden();
    }

    public function test_my_courses_lists_only_my_courses_with_status_and_students(): void
    {
        $mine = Course::factory()->for($this->instructor, 'instructor')->enrolling()->create(['title' => 'My database course', 'max_students' => 10]);
        CourseEnrollment::factory()->count(2)->for($mine)->approved()->create();
        Course::factory()->create(['title' => 'Somebody else course']);

        $this->actingAs($this->instructor)->get(route('instructor.courses.index'))
            ->assertOk()
            ->assertSeeInOrder(['My database course', 'Accepting enrolments', 'Free', '2 / 10'])
            ->assertDontSee('Somebody else course');
    }

    public function test_a_returned_course_shows_the_admins_note(): void
    {
        $course = Course::factory()->for($this->instructor, 'instructor')->create(['review_note' => 'Please add a longer description.']);

        $this->actingAs($this->instructor)->get(route('instructor.courses.edit', $course))
            ->assertSee('An admin asked for changes')
            ->assertSee('Please add a longer description.');
    }

    public function test_drafts_without_students_can_be_deleted_but_listed_courses_cannot(): void
    {
        Storage::fake('public');
        $draft = Course::factory()->for($this->instructor, 'instructor')->create();
        $listed = Course::factory()->for($this->instructor, 'instructor')->enrolling()->create();

        $this->actingAs($this->instructor)->delete(route('instructor.courses.destroy', $draft))->assertRedirect(route('instructor.courses.index'));
        $this->assertModelMissing($draft);

        $this->actingAs($this->instructor)->delete(route('instructor.courses.destroy', $listed))->assertForbidden();
    }

    public function test_an_archived_course_is_frozen_for_its_instructor(): void
    {
        $course = Course::factory()->for($this->instructor, 'instructor')->create(['status' => CourseStatus::Archived]);

        $this->actingAs($this->instructor)->get(route('instructor.courses.edit', $course))->assertOk()->assertSee('An admin archived this course')->assertDontSee('Save changes');
        $this->actingAs($this->instructor)->put(route('instructor.courses.update', $course), $this->input())->assertForbidden();
    }

    public function test_members_can_suggest_a_category_which_admins_hear_about(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($this->instructor)->postJson(route('instructor.course-categories.suggest'), [
            'category_name' => '  Data   Science ', 'category_description' => 'Statistics and machine learning.',
        ])->assertCreated()->assertJsonPath('message', fn (string $message): bool => str_contains($message, '“Data Science” was sent to the admins'));

        $suggestion = CourseCategory::where('name', 'Data Science')->sole();
        $this->assertFalse($suggestion->is_active);
        $this->assertTrue($suggestion->suggestedBy->is($this->instructor));
        $this->assertSame('Sara Khan suggested the course category “Data Science”', $admin->notifications()->sole()->data['message']);

        $this->actingAs($this->instructor)->get(route('instructor.courses.create'))->assertDontSee('<option value="'.$suggestion->id.'"', false);
    }

    public function test_suggestions_must_be_new_and_limited_per_member(): void
    {
        $this->actingAs($this->instructor)->postJson(route('instructor.course-categories.suggest'), ['category_name' => 'databases'])
            ->assertUnprocessable()->assertJsonValidationErrors(['category_name' => 'This category already exists or has already been suggested.']);

        CourseCategory::factory()->count(3)->suggested($this->instructor)->create();

        $this->actingAs($this->instructor)->postJson(route('instructor.course-categories.suggest'), ['category_name' => 'Robotics'])
            ->assertUnprocessable()->assertJsonPath('message', fn (string $message): bool => str_contains($message, '3 suggestions waiting'));
    }

    public function test_approving_a_suggestion_tells_the_member(): void
    {
        $suggestion = CourseCategory::factory()->suggested($this->instructor)->create(['name' => 'Data Science']);

        $this->actingAs(User::factory()->admin()->create())->post(route('admin.course-categories.approve', $suggestion));

        $notification = $this->instructor->notifications()->sole();
        $this->assertSame('Your suggested course category “Data Science” was approved', $notification->data['message']);
    }

    public function test_the_member_menu_has_a_teaching_section_for_members_who_teach(): void
    {
        $this->instructor->forceFill(['teaches_courses' => true])->save();

        $this->actingAs($this->instructor)->get(route('dashboard'))
            ->assertSee('Teaching')
            ->assertSee(route('instructor.courses.index'));
    }
}
