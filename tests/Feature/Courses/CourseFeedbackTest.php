<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\CourseStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseFeedback;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use App\Notifications\CourseFeedbackLink;
use App\Services\Course\CourseDuplicator;
use App\Services\Course\FeedbackQuestions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CourseFeedbackTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->enrolling()->create(['title' => 'Cloud Computing']);
        $this->course->forceFill(['feedback_open' => true, 'feedback_token' => str_repeat('a', 32), 'feedback_email_domain' => 'pucit.edu.pk', 'feedback_roster_only' => true])->save();
        $this->student = User::factory()->create(['name' => 'Honest Student']);
        CourseEnrollment::factory()->for($this->course)->for($this->student)->approved()->create();
    }

    private function link(): string
    {
        return route('feedback.show', $this->course->feedback_token);
    }

    private function roster(string $rollNumber, ?User $user = null): CourseRosterEntry
    {
        $entry = CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => $rollNumber, 'email' => null]);
        $entry->forceFill(['user_id' => $user?->id])->save();

        return $entry;
    }

    /**
     * Asks for the personal link and returns the address in the email.
     */
    private function personalLink(string $email): string
    {
        Notification::fake();
        $this->post(route('feedback.email', $this->course->feedback_token), ['email' => $email])->assertRedirect($this->link())->assertSessionHas('success');
        $url = null;
        Notification::assertSentOnDemand(CourseFeedbackLink::class, function (CourseFeedbackLink $mail, array $channels, AnonymousNotifiable $to) use ($email, &$url): bool {
            $url = $mail->url;

            return $to->routes['mail'] === mb_strtolower($email);
        });

        return $url;
    }

    public function test_an_enrolled_student_answers_once(): void
    {
        $this->actingAs($this->student)->get(route('classroom.show', $this->course))->assertSee('data-feedback-request', false);
        $page = $this->actingAs($this->student)->get(route('classroom.feedback', $this->course))->assertOk()->assertSee('without names');

        foreach ([...FeedbackQuestions::ratings(), ...FeedbackQuestions::TEXTS] as $question) {
            $page->assertSee($question);
        }

        $answers = ['overall' => '4', 'explains' => '5', 'marking' => '', 'pace' => 'fast', 'improve' => ' More labs ', 'liked' => '', 'made_up' => 'x'];
        $this->actingAs($this->student)->post(route('classroom.feedback.store', $this->course), ['answers' => $answers])
            ->assertRedirect(route('classroom.feedback', $this->course))->assertSessionHas('success');

        $feedback = CourseFeedback::sole();
        $this->assertEquals(['overall' => 4, 'explains' => 5, 'pace' => 'fast', 'improve' => 'More labs'], $feedback->answers);
        $this->assertFalse($feedback->is_from_link);
        $this->assertSame($this->student->id, $feedback->user_id);

        $this->actingAs($this->student)->post(route('classroom.feedback.store', $this->course), ['answers' => ['overall' => 1]])->assertSessionHas('error');
        $this->assertSame(1, CourseFeedback::count());
        $this->actingAs($this->student)->get(route('classroom.feedback', $this->course))->assertSee('data-feedback-sent', false)->assertDontSee('data-feedback-form', false);
        $this->actingAs($this->student)->get(route('classroom.show', $this->course))->assertDontSee('data-feedback-request', false);
    }

    public function test_the_order_of_results_does_not_follow_the_order_of_answering(): void
    {
        // Version 4 ids are random; the default ones are ordered by time.
        $this->assertSame('4', CourseFeedback::factory()->for($this->course)->create()->id[14]);
    }

    public function test_the_overall_rating_is_required_and_answers_are_checked(): void
    {
        $this->actingAs($this->student)->post(route('classroom.feedback.store', $this->course), [
            'answers' => ['explains' => 6, 'pace' => 'warp', 'liked' => str_repeat('a', FeedbackQuestions::TEXT_MAX + 1)],
        ])->assertSessionHasErrors(['answers.overall', 'answers.explains', 'answers.pace', 'answers.liked']);
        $this->actingAs($this->student)->post(route('classroom.feedback.store', $this->course))->assertSessionHasErrors('answers');

        $this->assertSame(0, CourseFeedback::count());
    }

    public function test_a_student_without_an_account_answers_through_a_link_sent_to_their_university_email(): void
    {
        $entry = $this->roster('BITF23M001');
        $this->get($this->link())->assertOk()->assertSee('data-feedback-email', false)->assertSee('noindex', false);

        $url = $this->personalLink('BITF23M001@pucit.edu.pk');
        $page = $this->get($url)->assertOk()->assertSee('data-feedback-form', false);
        preg_match('/action="([^"]+form\?[^"]+)"/', $page->getContent(), $action);
        $this->post(html_entity_decode($action[1]), ['answers' => ['overall' => 3]])->assertSessionHas('success');

        $feedback = CourseFeedback::sole();
        $this->assertTrue($feedback->is_from_link);
        $this->assertSame([$entry->id, 'bitf23m001@pucit.edu.pk', null], [$feedback->course_roster_entry_id, $feedback->email, $feedback->user_id]);

        $this->get($url)->assertSee('data-feedback-sent', false);
        $this->post($url, ['answers' => ['overall' => 1]])->assertSessionHas('error');
        // A second link for the same student is sent as usual (so nobody learns who answered) but opens no new form.
        $this->get($this->personalLink('bitf23m001@pucit.edu.pk'))->assertSee('data-feedback-sent', false);
        $this->assertSame(1, CourseFeedback::count());
    }

    public function test_only_allowed_emails_get_a_link(): void
    {
        Notification::fake();
        $this->roster('BITF23M001');
        $ask = fn (string $email) => $this->post(route('feedback.email', $this->course->feedback_token), ['email' => $email]);

        $ask('bitf23m001@gmail.com')->assertSessionHasErrors(['email' => 'Use your pucit.edu.pk email address.']);
        $ask('bitf23m999@pucit.edu.pk')->assertSessionHasErrors('email');
        $ask('not-an-email')->assertSessionHasErrors('email');
        Notification::assertNothingSent();

        $this->course->forceFill(['feedback_roster_only' => false])->save();
        $ask('bitf23m999@pucit.edu.pk')->assertSessionHasNoErrors();
        Notification::assertSentOnDemandTimes(CourseFeedbackLink::class, 1);
    }

    public function test_an_address_gets_a_few_emails_only(): void
    {
        $this->roster('BITF23M001');
        Notification::fake();

        foreach (range(1, 4) as $try) {
            $response = $this->post(route('feedback.email', $this->course->feedback_token), ['email' => 'bitf23m001@pucit.edu.pk']);
        }

        $response->assertSessionHasErrors('email');
        Notification::assertSentOnDemandTimes(CourseFeedbackLink::class, 3);
    }

    public function test_changed_and_expired_personal_links_do_not_work(): void
    {
        $this->roster('BITF23M001');
        $url = $this->personalLink('bitf23m001@pucit.edu.pk');

        $this->get($url.'x')->assertRedirect($this->link());
        $this->post(route('feedback.personal.store', $this->course->feedback_token), ['answers' => ['overall' => 5]])->assertRedirect($this->link());
        $this->travel(8)->days();
        $this->get($url)->assertRedirect($this->link())->assertSessionHas('error');
        $this->post($url, ['answers' => ['overall' => 5]])->assertRedirect($this->link());
        $this->get(route('feedback.show', str_repeat('b', 32)))->assertNotFound();
        $this->assertSame(0, CourseFeedback::count());
    }

    public function test_the_account_and_the_university_email_of_one_student_count_once(): void
    {
        $this->roster('BITF23M002', $this->student);

        $this->actingAs($this->student)->post(route('classroom.feedback.store', $this->course), ['answers' => ['overall' => 5]])->assertSessionHas('success');
        auth()->logout();
        $url = $this->personalLink('bitf23m002@pucit.edu.pk');
        $this->get($url)->assertSee('data-feedback-sent', false);
        $this->post($url, ['answers' => ['overall' => 1]])->assertSessionHas('error');
        $this->assertSame(1, CourseFeedback::count());
    }

    public function test_signing_up_or_joining_the_roster_later_gives_no_second_answer(): void
    {
        CourseFeedback::factory()->for($this->course)->create(['respondent_key' => 'email:'.$this->student->email, 'email' => $this->student->email]);
        $this->actingAs($this->student)->post(route('classroom.feedback.store', $this->course), ['answers' => ['overall' => 5]])->assertSessionHas('error');

        $other = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($other)->approved()->create();
        CourseFeedback::factory()->for($this->course)->create(['respondent_key' => 'user:'.$other->id, 'user_id' => $other->id]);
        $this->roster('BITF23M009', $other);
        $this->actingAs($other)->post(route('classroom.feedback.store', $this->course), ['answers' => ['overall' => 5]])->assertSessionHas('error');
        $this->assertSame(2, CourseFeedback::count());
    }

    public function test_without_a_limit_on_emails_the_link_is_off(): void
    {
        $this->course->forceFill(['feedback_email_domain' => null, 'feedback_roster_only' => false])->save();

        $this->get($this->link())->assertSee('data-feedback-closed', false);
        $this->post(route('feedback.email', $this->course->feedback_token), ['email' => 'any@example.com'])->assertSessionHas('error');
        $this->actingAs($this->course->instructor)->get(route('instructor.courses.feedback', $this->course))->assertSee('data-feedback-link-off', false);
    }

    public function test_admins_see_who_sent_each_answer_and_instructors_do_not(): void
    {
        $entry = $this->roster('BITF23M003');
        CourseFeedback::factory()->for($this->course)->create(['user_id' => $this->student->id, 'answers' => ['overall' => 2, 'improve' => 'Slow down']]);
        CourseFeedback::factory()->for($this->course)->create(['course_roster_entry_id' => $entry->id, 'email' => 'bitf23m003@pucit.edu.pk']);
        CourseFeedback::factory()->for($this->course)->create();
        $names = route('admin.courses.feedback', $this->course);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get($names)->assertOk()->assertSee('Honest Student')->assertSee('Slow down')->assertSee('BITF23M003')->assertSee('bitf23m003@pucit.edu.pk');
        $this->actingAs($admin)->get(route('admin.courses.show', $this->course))->assertSee($names);

        $this->actingAs($this->course->instructor)->get($names)->assertForbidden();
        $this->actingAs($this->course->instructor)->get(route('instructor.courses.feedback', $this->course))
            ->assertSee('Slow down')->assertDontSee('Honest Student')->assertDontSee('bitf23m003')->assertDontSee('BITF23M003');

        // An admin who teaches the course is its instructor.
        $this->course->instructor()->associate($admin)->save();
        $this->actingAs($admin)->get($names)->assertForbidden();
        $this->actingAs($admin)->get(route('admin.courses.show', $this->course))->assertDontSee($names);
    }

    public function test_enrolled_students_are_sent_from_the_link_to_the_classroom_form(): void
    {
        $this->actingAs($this->student)->get($this->link())->assertRedirect(route('classroom.feedback', $this->course));
    }

    public function test_only_students_of_the_course_answer_in_the_classroom(): void
    {
        $url = route('classroom.feedback', $this->course);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs($this->course->instructor)->get($url)->assertOk()->assertSee('data-feedback-preview', false);
        $this->actingAs($this->course->instructor)->post($url, ['answers' => ['overall' => 5]])->assertForbidden();
        $this->assertSame(0, CourseFeedback::count());
    }

    public function test_a_closed_form_takes_no_answers(): void
    {
        $this->course->forceFill(['feedback_open' => false])->save();

        $this->get($this->link())->assertOk()->assertSee('data-feedback-closed', false);
        $this->post(route('feedback.email', $this->course->feedback_token), ['email' => 'a@pucit.edu.pk'])->assertSessionHas('error');
        $this->actingAs($this->student)->get(route('classroom.feedback', $this->course))->assertSee('data-feedback-closed', false);
        $this->actingAs($this->student)->post(route('classroom.feedback.store', $this->course), ['answers' => ['overall' => 5]])->assertSessionHas('error');
        $this->assertSame(0, CourseFeedback::count());
    }

    public function test_the_instructor_opens_closes_and_limits_the_form(): void
    {
        $course = Course::factory()->enrolling()->create();
        CourseEnrollment::factory()->for($course)->for($this->student)->approved()->create();
        $page = route('instructor.courses.feedback', $course);

        $this->actingAs($this->student)->get($page)->assertForbidden();
        $this->actingAs($this->student)->post(route('instructor.courses.feedback.open', $course))->assertForbidden();

        $this->actingAs($course->instructor)->get($page)->assertOk()->assertSee('Open feedback')->assertDontSee('data-feedback-link', false);
        $this->actingAs($course->instructor)->post(route('instructor.courses.feedback.open', $course), ['notify_students' => '1', 'feedback_email_domain' => '@PUCIT.edu.pk'])->assertRedirect($page);
        $this->assertTrue($course->refresh()->feedback_open);
        $this->assertSame(route('classroom.feedback', $course, absolute: false), $this->student->notifications()->sole()->data['url']);
        $first = route('feedback.show', $course->feedback_token);
        $this->actingAs($course->instructor)->get($page)->assertSee($first);

        $settings = route('instructor.courses.feedback.settings', $course);
        $this->assertSame(['pucit.edu.pk', false], [$course->feedback_email_domain, $course->feedback_roster_only]);
        $this->actingAs($course->instructor)->put($settings, ['feedback_email_domain' => 'not a domain'])->assertSessionHasErrors('feedback_email_domain');
        $this->actingAs($this->student)->put($settings)->assertForbidden();
        $this->actingAs($course->instructor)->put($settings, ['feedback_email_domain' => '', 'feedback_roster_only' => '1'])->assertRedirect($page);
        $this->assertSame([null, true], [$course->refresh()->feedback_email_domain, $course->feedback_roster_only]);

        $token = $course->refresh()->feedback_token;
        $this->actingAs($course->instructor)->post(route('instructor.courses.feedback.close', $course));
        $this->assertFalse($course->refresh()->feedback_open);
        $this->actingAs($course->instructor)->post(route('instructor.courses.feedback.open', $course));
        $this->assertSame($token, $course->refresh()->feedback_token);
        $this->assertSame(1, $this->student->notifications()->count());

        $draft = Course::factory()->for($course->instructor, 'instructor')->create(['status' => CourseStatus::Draft]);
        $this->actingAs($course->instructor)->post(route('instructor.courses.feedback.open', $draft))->assertSessionHas('error');
        $this->assertFalse($draft->refresh()->feedback_open);
    }

    public function test_results_show_from_three_answers_on(): void
    {
        $page = route('instructor.courses.feedback', $this->course);
        $give = fn (array $answers, bool $isFromLink = false): CourseFeedback => CourseFeedback::factory()->for($this->course)->create(['answers' => $answers, 'is_from_link' => $isFromLink]);

        $give(['overall' => 5, 'explains' => 4, 'pace' => 'fast', 'improve' => 'More <b>labs</b>']);
        $give(['overall' => 4, 'explains' => 5]);
        $this->actingAs($this->course->instructor)->get($page)->assertOk()->assertSee('2 answers so far.')->assertDontSee('More')->assertDontSee('data-feedback-overall', false);

        $give(['overall' => 3], true);
        $this->actingAs($this->course->instructor)->get($page)->assertOk()
            ->assertSee('data-feedback-overall', false)->assertSee('from 3 answers')->assertSee('2 of 1 enrolled students')->assertSee('1 through the link')
            ->assertSeeInOrder(['The instructor explained the topics clearly.', '4.5', '(2)'])
            ->assertSee('Too fast: 1')->assertSee('More &lt;b&gt;labs&lt;/b&gt;', false)
            ->assertDontSee('Honest Student');
    }

    public function test_a_copy_of_the_course_starts_without_feedback(): void
    {
        $copy = app(CourseDuplicator::class)->duplicate($this->course)->refresh();

        $this->assertFalse($copy->feedback_open);
        $this->assertNull($copy->feedback_token);
    }
}
