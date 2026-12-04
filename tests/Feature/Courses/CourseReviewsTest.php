<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\CourseStatus;
use App\Enums\NotificationKind;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseReview;
use App\Models\Course\CourseSection;
use App\Models\Course\LectureProgress;
use App\Models\User;
use App\Services\Course\CourseRatings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseReviewsTest extends TestCase
{
    use RefreshDatabase;

    private function startedStudent(Course $course, string $name = 'Ayesha'): User
    {
        $enrollment = CourseEnrollment::factory()->for($course)->for(User::factory()->create(['name' => $name]))->approved()->create();
        $lecture = CourseLecture::factory()->for(CourseSection::factory()->for($course), 'section')->create();
        LectureProgress::factory()->for($enrollment, 'enrollment')->for($lecture, 'lecture')->create();

        return $enrollment->user;
    }

    public function test_a_student_who_started_rates_the_course_and_the_average_updates(): void
    {
        $course = Course::factory()->enrolling()->selfPaced()->create();
        $ayesha = $this->startedStudent($course);
        $bilal = $this->startedStudent($course, 'Bilal');

        $this->actingAs($ayesha)->get(route('courses.show', $course))->assertSee('How was this course?');
        $this->actingAs($ayesha)->post(route('courses.reviews.store', $course), ['rating' => 6])->assertSessionHasErrorsIn('review', 'rating');
        $this->actingAs($ayesha)->post(route('courses.reviews.store', $course), ['rating' => 5, 'body' => 'Clear and practical.'])
            ->assertSessionHas('success', 'Thanks for your review!');
        $this->actingAs($bilal)->post(route('courses.reviews.store', $course), ['rating' => 4]);

        $course->refresh();
        $this->assertSame(['4.50', 2], [$course->rating_average, $course->rating_count]);
        $this->assertSame(NotificationKind::CourseReviewed->value, $course->instructor->notifications()->latest()->first()->data['kind']);

        // Editing keeps one review and doesn't notify again.
        $this->actingAs($ayesha)->post(route('courses.reviews.store', $course), ['rating' => 3, 'body' => 'Good, but too fast.'])->assertSessionHas('success', 'Your review is updated.');
        $this->assertSame(2, CourseReview::count());
        $this->assertSame('3.50', $course->fresh()->rating_average);
        $this->assertSame(2, $course->instructor->notifications()->count());

        $this->get(route('courses.show', $course))->assertSee('Good, but too fast.')->assertSee('(2 reviews)');
        $this->get(route('courses.index'))->assertSee('3.5');

        $this->actingAs($bilal)->delete(route('courses.reviews.destroy', $course));
        $this->assertSame(['3.00', 1], [$course->fresh()->rating_average, $course->fresh()->rating_count]);
    }

    public function test_only_students_who_started_can_review(): void
    {
        $selfPaced = Course::factory()->enrolling()->selfPaced()->create();
        $justJoined = CourseEnrollment::factory()->for($selfPaced)->approved()->create()->user;
        $instructorLed = Course::factory()->enrolling()->create();
        $classmate = CourseEnrollment::factory()->for($instructorLed)->approved()->create()->user;

        $this->actingAs($justJoined)->post(route('courses.reviews.store', $selfPaced), ['rating' => 5])->assertForbidden();
        $this->actingAs($justJoined)->get(route('courses.show', $selfPaced))->assertSee("You can review the course once you've started it.", false);
        $this->actingAs(User::factory()->create())->post(route('courses.reviews.store', $selfPaced), ['rating' => 1])->assertForbidden();
        $this->actingAs($selfPaced->instructor)->post(route('courses.reviews.store', $selfPaced), ['rating' => 5])->assertForbidden();

        $this->actingAs($classmate)->post(route('courses.reviews.store', $instructorLed), ['rating' => 5])->assertForbidden();
        $instructorLed->forceFill(['status' => CourseStatus::InProgress])->save();
        $this->actingAs($classmate)->post(route('courses.reviews.store', $instructorLed), ['rating' => 5])->assertRedirect();
    }

    public function test_the_instructor_replies_and_admins_hide_reviews(): void
    {
        $course = Course::factory()->enrolling()->selfPaced()->create();
        $student = $this->startedStudent($course);
        $review = CourseReview::factory()->for($course)->for($student)->create(['rating' => 1, 'body' => 'Rude words here']);
        app(CourseRatings::class)->refresh($course);

        $this->actingAs($student)->post(route('courses.reviews.reply', [$course, $review]), ['instructor_reply' => 'Hi'])->assertForbidden();
        $this->actingAs($course->instructor)->post(route('courses.reviews.reply', [$course, $review]), ['instructor_reply' => 'Sorry to hear that; lesson 3 is now clearer.']);
        $this->assertSame(NotificationKind::ReviewReplied->value, $student->notifications()->sole()->data['kind']);
        $this->get(route('courses.show', $course))->assertSee('lesson 3 is now clearer.');

        $this->actingAs($course->instructor)->post(route('courses.reviews.hide', [$course, $review]))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->post(route('courses.reviews.hide', [$course, $review]));

        $this->assertTrue($review->fresh()->is_hidden);
        $this->assertSame([null, 0], [$course->fresh()->rating_average, $course->fresh()->rating_count]);
        $this->actingAs(User::factory()->create())->get(route('courses.show', $course))->assertDontSee('Rude words here');
    }
}
