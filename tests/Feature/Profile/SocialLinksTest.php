<?php

namespace Tests\Feature\Profile;

use App\Enums\Gender;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SocialLinksTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'name' => 'Irfan Farooq',
            'slug' => 'irfan-farooq',
            'email' => 'irfan@example.com',
            'is_bio_public' => true,
        ], $attributes));
    }

    /**
     * @param  array<int, array<string, string>>  $links
     * @return array<string, mixed>
     */
    private function input(array $links): array
    {
        return [
            'name' => 'Irfan Farooq',
            'email' => 'irfan@example.com',
            'gender' => Gender::Male->value,
            'bio' => 'I teach PHP and databases.',
            'is_bio_public' => '1',
            'social_links' => $links,
        ];
    }

    public function test_links_are_saved_in_order_with_https_and_empty_rows_dropped(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)->patch(route('profile.update'), $this->input([
            ['platform' => 'linkedin', 'url' => 'linkedin.com/in/irfan-farooq'],
            ['platform' => '', 'url' => ''],
            ['platform' => 'github', 'url' => 'http://github.com/irfan-farooq'],
        ]))->assertSessionHasNoErrors();

        $this->assertSame([
            ['platform' => 'linkedin', 'url' => 'https://linkedin.com/in/irfan-farooq'],
            ['platform' => 'github', 'url' => 'https://github.com/irfan-farooq'],
        ], $user->fresh()->social_links);
    }

    public function test_a_link_must_belong_to_the_chosen_platform(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)->patch(route('profile.update'), $this->input([
            ['platform' => 'linkedin', 'url' => 'github.com/irfan-farooq'],
        ]))->assertSessionHasErrors(['social_links.0.url' => 'Enter a LinkedIn link like linkedin.com/in/your-name.']);

        $this->assertNull($user->fresh()->social_links);
    }

    public function test_the_message_reads_naturally_for_every_platform(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)->patch(route('profile.update'), $this->input([
            ['platform' => 'orcid', 'url' => 'orcid.org/00-99'],
        ]))->assertSessionHasErrors(['social_links.0.url' => 'Enter an ORCID link like orcid.org/0000-0002-1825-0097.']);
    }

    public function test_each_platform_once_a_known_platform_and_a_link_are_required(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)->patch(route('profile.update'), $this->input([
            ['platform' => 'github', 'url' => 'github.com/one'],
            ['platform' => 'github', 'url' => 'github.com/two'],
            ['platform' => 'myspace', 'url' => 'myspace.com/irfan'],
            ['platform' => 'x', 'url' => ''],
        ]))->assertSessionHasErrors([
            'social_links.1.platform' => 'Each platform can be added once.',
            'social_links.2.platform' => 'Choose one of the listed platforms.',
            'social_links.3.url' => 'Enter the link, or remove this row.',
        ]);
    }

    public function test_removing_every_row_clears_the_links(): void
    {
        $user = $this->createUser(['social_links' => [['platform' => 'github', 'url' => 'https://github.com/irfan']]]);

        $this->actingAs($user)->patch(route('profile.update'), $this->input([]))->assertSessionHasNoErrors();

        $this->assertSame([], $user->fresh()->socialProfiles());
    }

    public function test_links_show_on_the_bio_page_and_under_posts_only_while_the_bio_is_public(): void
    {
        $user = $this->createUser([
            'bio' => str_repeat('A long line about my teaching. ', 12)."\nSecond paragraph.",
            'social_links' => [['platform' => 'linkedin', 'url' => 'https://linkedin.com/in/irfan-farooq']],
        ]);
        $post = Post::factory()->for($user)->for(Category::factory())->published()->create();

        $this->get(route('users.bio', $user->slug))
            ->assertSee('href="https://linkedin.com/in/irfan-farooq"', false)
            ->assertSee('rel="me noopener nofollow ugc"', false);

        $this->get(route('posts.show', $post))
            ->assertSee('href="https://linkedin.com/in/irfan-farooq"', false)
            ->assertSee('Second paragraph.')
            ->assertSee(str_repeat('A long line about my teaching. ', 12), false);

        $user->update(['is_bio_public' => false]);

        $this->get(route('posts.show', $post))->assertDontSee('linkedin.com/in/irfan-farooq');
    }

    public function test_profile_page_offers_the_platforms_with_their_patterns(): void
    {
        $this->actingAs($this->createUser())->get(route('profile.edit'))
            ->assertSee('socialLinksEditor', false)
            ->assertSee('Google Scholar')
            ->assertSee('Add a link');
    }
}
