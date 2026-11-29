<?php

namespace Tests\Feature\Posts;

use App\Enums\NotificationKind;
use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\PostShareLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShareLinksTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['name' => 'Sara Khan']);
        $this->post = Post::factory()->for($this->owner)->private()->create(['title' => 'Family recipes', 'body' => '<p>Secret biryani.</p>']);
    }

    private function link(array $attributes = []): PostShareLink
    {
        return PostShareLink::factory()->for($this->post)->create($attributes);
    }

    public function test_the_owner_creates_a_link_with_a_random_or_chosen_code(): void
    {
        $this->actingAs($this->owner)->post(route('posts.share-links.store', $this->post), ['channel' => 'whatsapp', 'recipient' => '+92 300 1234567'])
            ->assertRedirect(route('posts.edit', $this->post).'#share-links');

        $random = PostShareLink::sole();
        $this->assertMatchesRegularExpression('/^[0-9]{4}$/', $random->code);
        $this->assertSame('WhatsApp: +92 300 1234567', $random->label());
        $this->assertSame('https://wa.me/923001234567?text='.rawurlencode("Family recipes\n".$random->url()), $random->whatsappUrl());

        $this->actingAs($this->owner)->post(route('posts.share-links.store', $this->post), [
            'channel' => 'facebook', 'recipient' => 'ali.raza', 'code' => '258013', 'expires_at' => '2030-01-01T10:00', 'timezone' => 'Asia/Karachi',
        ])->assertSessionHasNoErrors();

        $chosen = PostShareLink::latest('id')->first();
        $this->assertSame('258013', $chosen->code);
        $this->assertSame('2030-01-01 05:00:00', $chosen->expires_at->toDateTimeString());
        $this->assertNotSame('258013', $chosen->getRawOriginal('code'));

        $this->actingAs($this->owner)->get(route('posts.edit', $this->post))
            ->assertSee('Share with a link')->assertSee('WhatsApp: +92 300 1234567')->assertSee('258013')->assertSee($random->token, false);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidLinks(): array
    {
        return [
            'code too short' => [['code' => '123'], 'code'],
            'code with letters' => [['code' => '12ab'], 'code'],
            'expiry in the past' => [['expires_at' => '2020-01-01T10:00'], 'expires_at'],
            'whatsapp without a number' => [['channel' => 'whatsapp', 'recipient' => 'Ali'], 'recipient'],
        ];
    }

    /**
     * @param  array<string, string>  $input
     */
    #[DataProvider('invalidLinks')]
    public function test_invalid_links_are_refused(array $input, string $field): void
    {
        $this->actingAs($this->owner)->post(route('posts.share-links.store', $this->post), $input)->assertSessionHasErrorsIn('shareLink', [$field]);
        $this->assertDatabaseCount('post_share_links', 0);
    }

    public function test_only_the_owner_and_only_private_or_restricted_posts(): void
    {
        $this->actingAs(User::factory()->create())->post(route('posts.share-links.store', $this->post), [])->assertForbidden();

        $public = Post::factory()->for($this->owner)->published()->create();
        $this->actingAs($this->owner)->post(route('posts.share-links.store', $public), [])->assertForbidden();

        $restricted = Post::factory()->for($this->owner)->restricted()->create();
        $this->actingAs($this->owner)->post(route('posts.share-links.store', $restricted), [])->assertSessionHasNoErrors();
    }

    public function test_anyone_with_the_link_and_the_code_can_read_the_post(): void
    {
        $link = $this->link(['code' => '4821']);

        $this->get(route('posts.show', $this->post))->assertNotFound();
        $this->get($link->url())->assertOk()->assertSee('Family recipes')->assertSee('Enter the code they gave you')->assertDontSee('Secret biryani.');

        $this->from($link->url())->post(route('share-links.unlock', $link->token), ['code' => '1111'])
            ->assertRedirect($link->url())
            ->assertSessionHasErrorsIn('code', ['code' => 'That code is not right. Ask Sara Khan for it.']);

        $this->post(route('share-links.unlock', $link->token), ['code' => ' 4821 '])->assertRedirect(route('posts.show', $this->post));
        $this->get(route('posts.show', $this->post))->assertOk()->assertSee('Secret biryani.', false)->assertSee('Shared with you privately');
        $this->get($link->url())->assertRedirect(route('posts.show', $this->post));

        $link->refresh();
        $this->assertSame(1, $link->views_count);
        $this->assertNotNull($link->last_used_at);
    }

    public function test_guessing_codes_is_slowed_down(): void
    {
        $link = $this->link();

        foreach (range(1, 5) as $attempt) {
            $this->post(route('share-links.unlock', $link->token), ['code' => '000'.$attempt]);
        }

        $this->post(route('share-links.unlock', $link->token), ['code' => '4821'])->assertTooManyRequests();
    }

    public function test_access_ends_when_the_link_expires_is_turned_off_or_the_post_is_no_longer_private(): void
    {
        $link = $this->link();
        $this->post(route('share-links.unlock', $link->token), ['code' => '4821']);

        $link->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->get(route('posts.show', $this->post))->assertNotFound();

        $link->forceFill(['expires_at' => null])->save();
        $this->get(route('posts.show', $this->post))->assertOk();

        $this->actingAs($this->owner)->delete(route('posts.share-links.destroy', [$this->post, $link]));
        auth()->logout();
        $this->get(route('posts.show', $this->post))->assertNotFound();
        $this->get($link->url())->assertNotFound();

        $draftLink = PostShareLink::factory()->for(Post::factory()->draft())->create();
        $this->get($draftLink->url())->assertNotFound();
        $this->get(route('share-links.show', 'unknowntoken12345678901234'))->assertNotFound();
    }

    public function test_an_expired_link_lets_the_reader_ask_for_more_time_once(): void
    {
        $link = $this->link(['expires_at' => now()->subDay()]);

        $this->get($link->url())->assertOk()->assertSee('This link has expired')->assertSee('Ask Sara Khan for more time');
        $this->post(route('share-links.unlock', $link->token), ['code' => '4821'])->assertNotFound();

        $this->post(route('share-links.more-time', $link->token), ['message' => 'Ali here, still reading.'])->assertRedirect();
        $this->post(route('share-links.more-time', $link->token), ['message' => 'Again']);

        $notification = $this->owner->notifications()->sole();
        $this->assertSame(NotificationKind::ShareLinkExtensionRequested->value, $notification->data['kind']);
        $this->assertSame('Someone asked for more time to read “Family recipes” (WhatsApp: +92 300 1234567)', $notification->data['message']);
        $this->assertSame('Ali here, still reading.', $notification->data['excerpt']);
        $this->get($link->url())->assertSee('More time was already asked for.');

        $this->actingAs($this->owner)->get(route('posts.edit', $this->post))->assertSee('A reader asked for more time');
        $this->actingAs($this->owner)->put(route('posts.share-links.update', [$this->post, $link]), ['expires_at' => now()->addWeek()->format('Y-m-d\TH:i')])
            ->assertSessionHasNoErrors();

        $link->refresh();
        $this->assertFalse($link->isExpired());
        $this->assertNull($link->extension_requested_at);

        $this->actingAs($this->owner)->put(route('posts.share-links.update', [$this->post, $link]), ['expires_at' => '']);
        $this->assertNull($link->fresh()->expires_at);
    }

    public function test_a_link_cannot_be_reached_through_another_post(): void
    {
        $link = $this->link();
        $otherPost = Post::factory()->for($this->owner)->private()->create();

        $this->actingAs($this->owner)->delete(route('posts.share-links.destroy', [$otherPost, $link]))->assertNotFound();
        $this->assertModelExists($link);
        $this->assertSame(PostStatus::Private, $this->post->status);
    }
}
