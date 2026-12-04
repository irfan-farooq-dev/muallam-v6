<?php

namespace Tests\Feature;

use App\Enums\ContactSubject;
use App\Enums\NotificationKind;
use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContactAndLegalPagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Input a person sends: the form was shown 10 seconds ago and the hidden website_url field is empty.
     *
     * @param  array<string, string|int>  $overrides
     * @return array<string, string|int>
     */
    private function input(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Sara Ahmed',
            'email' => 'sara@example.com',
            'subject' => ContactSubject::Suggestion->value,
            'message' => 'Please add a dark mode to the site.',
            'website_url' => '',
            'form_rendered_at' => now()->subSeconds(10)->timestamp,
        ], $overrides);
    }

    public function test_contact_page_offers_the_old_sites_subjects(): void
    {
        $this->get(route('contact'))
            ->assertOk()
            ->assertSeeInOrder(['General feedback', 'Suggestion', 'Complaint', 'Marketing', 'Technical issue'])
            ->assertSee(config('muallam.contact_email'))
            ->assertSee('name="website_url"', false)
            ->assertSee('class="contact-trap" aria-hidden="true"', false)
            ->assertSee('name="form_rendered_at" value="'.now()->timestamp.'"', false);
    }

    public function test_signed_in_member_gets_name_and_email_filled_in(): void
    {
        $member = User::factory()->create(['name' => 'Bilal Khan', 'email' => 'bilal@example.com']);

        $this->actingAs($member)->get(route('contact'))
            ->assertSee('value="Bilal Khan"', false)
            ->assertSee('value="bilal@example.com"', false);
    }

    public function test_message_is_saved_and_admins_are_notified(): void
    {
        $admin = User::factory()->admin()->create();

        $this->post(route('contact.store'), $this->input(['email' => '  SARA@Example.com ']))
            ->assertRedirect(route('contact'))
            ->assertSessionHas('success', 'Thank you, your message has been sent. We will reply to sara@example.com as soon as we can.');

        $message = ContactMessage::sole();
        $this->assertSame('Sara Ahmed', $message->name);
        $this->assertSame('sara@example.com', $message->email);
        $this->assertSame(ContactSubject::Suggestion, $message->subject);
        $this->assertNull($message->user_id);
        $this->assertNull($message->read_at);
        $this->assertNotNull($message->ip_address);

        $notification = $admin->notifications()->sole()->data;
        $this->assertSame(NotificationKind::ContactMessage->value, $notification['kind']);
        $this->assertSame('New message from Sara Ahmed: Suggestion', $notification['message']);
        $this->assertSame('/admin/messages/'.$message->id, $notification['url']);
    }

    public function test_opening_a_message_in_the_inbox_clears_its_bell_notification(): void
    {
        $admin = User::factory()->admin()->create();
        $this->post(route('contact.store'), $this->input());
        $this->assertSame(1, $admin->unreadNotifications()->count());

        $this->actingAs($admin)->get(route('admin.messages.show', ContactMessage::sole()))->assertOk();

        $this->assertSame(0, $admin->unreadNotifications()->count());
    }

    public function test_signed_in_sender_is_linked_to_the_message(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->post(route('contact.store'), $this->input());

        $this->assertTrue(ContactMessage::sole()->user->is($member));
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'missing name' => [['name' => ''], 'name'],
            'bad email' => [['email' => 'not-an-email'], 'email'],
            'no subject' => [['subject' => ''], 'subject'],
            'unknown subject' => [['subject' => 'lottery'], 'subject'],
            'message too short' => [['message' => 'Hi'], 'message'],
            'message too long' => [['message' => str_repeat('a', 5001)], 'message'],
        ];
    }

    /**
     * @param  array<string, string>  $overrides
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_message_is_rejected(array $overrides, string $field): void
    {
        $this->from(route('contact'))->post(route('contact.store'), $this->input($overrides))
            ->assertRedirect(route('contact'))
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('contact_messages', 0);
    }

    /**
     * @return array<string, array{array<string, string|int|null>}>
     */
    public static function botInput(): array
    {
        return [
            'hidden field filled in' => [['website_url' => 'http://spam.example']],
            'sent 1 second after the form appeared' => [['form_rendered_at' => 'one-second-ago']],
            'sent the moment the form appeared' => [['form_rendered_at' => 'now']],
            'no form timestamp' => [['form_rendered_at' => null]],
            'timestamp is not a number' => [['form_rendered_at' => 'yesterday']],
        ];
    }

    /**
     * @param  array<string, string|int|null>  $overrides
     */
    #[DataProvider('botInput')]
    public function test_bot_submissions_are_thanked_but_nothing_is_kept_or_sent(array $overrides): void
    {
        $admin = User::factory()->admin()->create();
        $overrides = array_map(fn (string|int|null $value): string|int|null => match ($value) {
            'one-second-ago' => now()->subSecond()->timestamp,
            'now' => now()->timestamp,
            default => $value,
        }, $overrides);

        $this->post(route('contact.store'), array_merge($this->input(), $overrides))
            ->assertRedirect(route('contact'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Thank you, your message has been sent. We will reply to sara@example.com as soon as we can.');

        $this->assertDatabaseCount('contact_messages', 0);
        $this->assertSame(0, $admin->notifications()->count());
    }

    public function test_bots_are_thanked_even_when_their_input_is_invalid(): void
    {
        $this->from(route('contact'))->post(route('contact.store'), $this->input(['website_url' => 'http://spam.example', 'email' => 'not-an-email']))
            ->assertRedirect(route('contact'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_message_sent_exactly_three_seconds_after_the_form_appeared_is_kept(): void
    {
        $this->post(route('contact.store'), $this->input(['form_rendered_at' => now()->subSeconds(3)->timestamp]))
            ->assertRedirect(route('contact'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('contact_messages', 1);
    }

    public function test_sending_is_limited_to_two_messages_a_minute(): void
    {
        $this->post(route('contact.store'), $this->input())->assertRedirect(route('contact'));
        $this->post(route('contact.store'), $this->input())->assertRedirect(route('contact'));

        $this->post(route('contact.store'), $this->input())->assertTooManyRequests();
        $this->assertDatabaseCount('contact_messages', 2);

        $this->travel(61)->seconds();
        $this->post(route('contact.store'), $this->input())->assertRedirect(route('contact'));
        $this->assertDatabaseCount('contact_messages', 3);
    }

    public function test_sending_is_limited_to_ten_messages_a_day(): void
    {
        foreach (range(1, 10) as $attempt) {
            $this->post(route('contact.store'), $this->input())->assertRedirect(route('contact'));
            $this->travel(31)->seconds();
        }

        $this->travel(5)->minutes();
        $this->post(route('contact.store'), $this->input())->assertTooManyRequests();
        $this->assertDatabaseCount('contact_messages', 10);
    }

    public function test_bot_submissions_count_towards_the_limit(): void
    {
        $this->post(route('contact.store'), $this->input(['website_url' => 'spam']));
        $this->post(route('contact.store'), $this->input(['website_url' => 'spam']));

        $this->post(route('contact.store'), $this->input())->assertTooManyRequests();
        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_admin_inbox_lists_filters_opens_and_deletes_messages(): void
    {
        $admin = User::factory()->admin()->create();
        $unread = ContactMessage::factory()->create(['name' => 'Unread Person', 'subject' => ContactSubject::Complaint, 'message' => 'The search is slow.']);
        ContactMessage::factory()->read()->create(['name' => 'Read Person', 'subject' => ContactSubject::Marketing]);

        $this->actingAs($admin)->get(route('admin.messages.index'))
            ->assertOk()
            ->assertSee('Unread Person')
            ->assertSee('Read Person')
            ->assertSee('1 unread.');
        $this->actingAs($admin)->get(route('admin.messages.index', ['status' => 'unread']))->assertSee('Unread Person')->assertDontSee('Read Person');
        $this->actingAs($admin)->get(route('admin.messages.index', ['subject' => 'marketing']))->assertSee('Read Person')->assertDontSee('Unread Person');
        $this->actingAs($admin)->get(route('admin.messages.index', ['search' => 'slow']))->assertSee('Unread Person')->assertDontSee('Read Person');

        $this->actingAs($admin)->get(route('admin.messages.show', $unread))
            ->assertOk()
            ->assertSee('The search is slow.')
            ->assertSee('mailto:'.$unread->email.'?subject=', false);
        $this->assertNotNull($unread->fresh()->read_at);

        $this->actingAs($admin)->post(route('admin.messages.unread', $unread))->assertRedirect(route('admin.messages.index'));
        $this->assertNull($unread->fresh()->read_at);

        $this->actingAs($admin)->delete(route('admin.messages.destroy', $unread))->assertRedirect(route('admin.messages.index'));
        $this->assertModelMissing($unread);
    }

    public function test_members_cannot_read_the_inbox(): void
    {
        $message = ContactMessage::factory()->create();
        $member = User::factory()->create();

        $this->actingAs($member)->get(route('admin.messages.index'))->assertForbidden();
        $this->actingAs($member)->get(route('admin.messages.show', $message))->assertForbidden();
        $this->actingAs($member)->delete(route('admin.messages.destroy', $message))->assertForbidden();
        $this->assertModelExists($message);
    }

    public function test_privacy_and_terms_pages_and_footer_links(): void
    {
        $this->get(route('privacy'))->assertOk()->assertSee('Privacy policy')->assertSee('Cookies and third parties')->assertSee(config('muallam.contact_email'));
        $this->get(route('terms'))->assertOk()->assertSee('Terms &amp; conditions', false)->assertSee('Content rules');

        $this->get(route('home'))
            ->assertSee(route('contact'))
            ->assertSee(route('privacy'))
            ->assertSee(route('terms'));
        $this->get(route('register'))->assertSee('By creating an account you agree to our');
    }

    public function test_new_pages_are_in_the_sitemap(): void
    {
        $this->get(route('sitemap'))
            ->assertOk()
            ->assertSee('<loc>'.route('contact').'</loc>', false)
            ->assertSee('<loc>'.route('privacy').'</loc>', false)
            ->assertSee('<loc>'.route('terms').'</loc>', false);
    }
}
