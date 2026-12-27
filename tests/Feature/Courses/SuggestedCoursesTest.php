<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\EnrollmentStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use App\Services\Course\SuggestedCourses;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SuggestedCoursesTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'bitf23m001@pucit.edu.pk';

    private function classFor(array $attributes = []): Course
    {
        return Course::factory()->enrolling()->create($attributes + ['title' => 'Cloud Computing', 'join_code' => 'CC2026', 'join_email_domain' => 'pucit.edu.pk']);
    }

    private function student(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['email' => self::EMAIL]);
    }

    /**
     * @return list<string>
     */
    private function titles(User $user): array
    {
        return app(SuggestedCourses::class)->for($user)->map(fn (array $match): string => $match['course']->title)->all();
    }

    public function test_a_new_student_is_taken_to_their_class_after_verifying(): void
    {
        Notification::fake();
        $course = $this->classFor();
        $url = route('courses.show', ['course' => $course, 'code' => 'CC2026']);

        $this->post(route('register.store'), ['name' => 'Fatima', 'email' => self::EMAIL, 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1'])
            ->assertRedirect(route('verification.notice'));
        $this->app['auth']->forgetGuards();
        $user = User::where('email', self::EMAIL)->sole();
        $this->get(route('verification.notice'))->assertSee('takes you to your course');

        // The address may be someone else's until it is verified: neither the class nor its code is shown.
        $this->get(route('dashboard'))->assertSee('data-suggested-course', false)->assertSee('Verify my email')->assertDontSee('Cloud Computing')->assertDontSee('CC2026');

        $link = '';
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$link): bool {
            $link = $notification->toMail($user)->actionUrl;

            return true;
        });
        $this->get($link)->assertRedirect($url.'#enrol');
        $this->get($url)->assertOk()->assertSee('id="enrol"', false)->assertSee('data-jump-to-enrol', false)->assertSee('value="CC2026"', false);

        $this->get(route('dashboard'))->assertSee('Cloud Computing')->assertSee($url.'#enrol', false);
        $this->get(route('learning.index'))->assertSee('data-suggested-course', false);

        $this->post(route('courses.enroll', $course), ['join_code' => 'CC2026'])->assertRedirect(route('classroom.show', $course));
        $this->get(route('dashboard'))->assertDontSee('data-suggested-course', false);
    }

    public function test_the_class_with_them_on_the_roster_comes_first_then_the_newest(): void
    {
        $mine = $this->classFor(['title' => 'My section', 'join_email_domain' => null]);
        CourseRosterEntry::factory()->for($mine)->create(['roll_number' => 'BITF23-M001', 'email' => null]);
        $this->classFor(['title' => 'Older']);
        $this->classFor(['title' => 'Newer']);

        $this->assertSame(['My section', 'Newer', 'Older'], $this->titles($user = $this->student()));
        $this->actingAs($user)->get(route('dashboard'))->assertSeeInOrder(["You're on the class list", 'My section', 'Not this one?', 'Newer', 'Older'], false);
    }

    public function test_only_matching_open_classes_are_suggested(): void
    {
        $course = $this->classFor();
        $this->classFor(['title' => 'Other university', 'join_email_domain' => 'lums.edu.pk']);
        $this->classFor(['title' => 'No limits', 'join_email_domain' => null]);
        $this->classFor(['title' => 'Class list only', 'roster_only' => true]);
        $this->classFor(['title' => 'Draft'])->forceFill(['status' => 'draft'])->save();
        $this->classFor(['title' => 'Started'])->forceFill(['status' => 'in_progress', 'allows_late_joining' => false])->save();

        $this->assertSame(['Cloud Computing'], $this->titles($this->student()));
        $this->assertSame(['Cloud Computing'], $this->titles($this->student(['email' => 'ali@student.pucit.edu.pk'])));
        // A Gmail address with a roll number proves nothing; an email on the roster does.
        $gmail = $this->student(['email' => 'bitf23m001@gmail.com']);
        $this->assertSame([], $this->titles($gmail));
        $noLimits = Course::where('title', 'No limits')->sole();
        $entry = CourseRosterEntry::factory()->for($noLimits)->create(['roll_number' => 'BITF23M001', 'email' => null]);
        $this->assertSame([], $this->titles($gmail));
        $entry->update(['email' => 'bitf23m001@gmail.com']);
        $this->assertSame(['No limits'], $this->titles($gmail));

        // Teachers have university emails too.
        $this->assertSame([], $this->titles($course->instructor));
        $this->assertSame([], $this->titles($this->student(['email' => 'teacher@pucit.edu.pk', 'teaches_courses' => true])));
    }

    public function test_students_who_left_dropped_or_joined_with_another_account_are_not_asked(): void
    {
        $course = $this->classFor();
        $entry = CourseRosterEntry::factory()->for($course)->create(['roll_number' => 'BITF23M001', 'email' => null]);
        $user = $this->student();
        $this->assertSame(['Cloud Computing'], $this->titles($user));

        $entry->forceFill(['dropped_on' => '2026-10-01'])->save();
        $this->assertSame([], $this->titles($user));

        $entry->forceFill(['dropped_on' => null, 'user_id' => User::factory()->create()->id])->save();
        $this->assertSame([], $this->titles($user));

        $entry->forceFill(['user_id' => null])->save();
        CourseEnrollment::factory()->for($course)->for($user)->create()->forceFill(['status' => EnrollmentStatus::Dropped])->save();
        $this->assertSame([], $this->titles($user));
    }

    public function test_a_course_they_came_from_wins_over_the_match(): void
    {
        $this->classFor();
        $user = User::factory()->unverified()->create(['email' => self::EMAIL]);
        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email), 'next' => '/courses/another-course']);

        $this->actingAs($user)->get($link)->assertRedirect('/courses/another-course');
    }
}
