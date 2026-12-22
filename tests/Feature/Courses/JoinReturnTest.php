<?php

namespace Tests\Feature\Courses;

use App\Models\Course\Course;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class JoinReturnTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private string $joinUrl;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->course = Course::factory()->enrolling()->create(['title' => 'Cloud Computing', 'join_code' => 'CC2026']);
        $this->joinUrl = route('courses.show', ['course' => $this->course, 'code' => 'CC2026']);
    }

    private function register(): User
    {
        $this->post(route('register.store'), [
            'name' => 'Fatima', 'email' => 'bitf23m001@pucit.edu.pk', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
        ])->assertRedirect(route('verification.notice'));

        // The next request loads the member from the database, as in a browser.
        $this->app['auth']->forgetGuards();

        return User::where('email', 'bitf23m001@pucit.edu.pk')->sole();
    }

    private function verificationLink(User $user): string
    {
        $link = '';
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$link): bool {
            $link = $notification->toMail($user)->actionUrl;

            return true;
        });

        return $link;
    }

    public function test_signing_up_from_the_join_link_comes_back_to_the_course(): void
    {
        $this->get($this->joinUrl)->assertOk();
        $user = $this->register();
        $this->get(route('verification.notice'))->assertSee('takes you back to the course');

        $this->get($this->verificationLink($user))->assertRedirect($this->joinUrl)
            ->assertSessionHas('success', 'Thanks! Your email address is now verified. One more step: join the course.');
        $this->get($this->joinUrl)->assertOk()->assertSee('value="CC2026"', false)->assertSee('Enrol for free');
        $this->post(route('courses.enroll', $this->course), ['join_code' => 'CC2026'])->assertRedirect(route('classroom.show', $this->course));
    }

    public function test_the_verification_link_works_in_another_browser(): void
    {
        $this->get($this->joinUrl);
        $user = $this->register();
        $link = $this->verificationLink($user);

        $this->app['auth']->logout();
        $this->flushSession();

        $this->get($link)->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'secret-pass-1'])->assertRedirect($link);
        $this->get($link)->assertRedirect($this->joinUrl);
    }

    public function test_signing_in_from_the_join_link_comes_back_to_the_course(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-1']);

        $this->get($this->joinUrl);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'secret-pass-1'])->assertRedirect($this->joinUrl);
    }

    public function test_signing_up_from_a_classroom_link_comes_back_to_it(): void
    {
        $url = route('classroom.attendance', $this->course);

        $this->get($url)->assertRedirect(route('login'));
        $user = $this->register();
        $this->get($this->verificationLink($user))->assertRedirect($url);
        $this->get($url)->assertForbidden()->assertSee("You haven't joined this course yet", false);
    }

    public function test_the_link_only_returns_to_course_pages(): void
    {
        $user = User::factory()->unverified()->create();
        $signed = fn (string $next): string => URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email), 'next' => $next]);

        $this->actingAs($user)->get($signed('https://evil.example/courses/x'))->assertRedirect(route('dashboard'));
        $this->actingAs($user)->get($signed('//evil.example'))->assertRedirect(route('dashboard'));
        // Changing the address in the email breaks its signature.
        $this->actingAs($user)->get(str_replace('dashboard', 'courses%2Fx', $signed('/dashboard')))->assertForbidden();
    }
}
