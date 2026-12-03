<?php

namespace Tests\Feature\Profile;

use App\Enums\ThemePreference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ThemePreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_members_follow_the_system_theme(): void
    {
        $user = User::factory()->create();

        $this->assertSame(ThemePreference::System, $user->fresh()->theme);
    }

    public function test_the_menu_switch_saves_the_theme_with_json(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('profile.theme.update'), ['theme' => 'dark'])
            ->assertOk()
            ->assertJson(['theme' => 'dark']);

        $this->assertSame(ThemePreference::Dark, $user->fresh()->theme);
    }

    public function test_the_profile_form_saves_the_theme_without_javascript(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('profile.edit'))
            ->patch(route('profile.theme.update'), ['theme' => 'light'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('success', 'Theme saved.');

        $this->assertSame(ThemePreference::Light, $user->fresh()->theme);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidThemes(): array
    {
        return [
            'missing' => [null],
            'unknown' => ['blue'],
        ];
    }

    #[DataProvider('invalidThemes')]
    public function test_an_unknown_theme_is_rejected(mixed $theme): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson(route('profile.theme.update'), ['theme' => $theme])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme');

        $this->assertSame(ThemePreference::System, $user->fresh()->theme);
    }

    public function test_guests_cannot_save_a_theme(): void
    {
        $this->patchJson(route('profile.theme.update'), ['theme' => 'dark'])->assertUnauthorized();
    }

    public function test_the_saved_theme_applies_to_public_and_member_pages(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->forceFill(['theme' => ThemePreference::Dark])->save();

        foreach ([route('home'), route('dashboard')] as $url) {
            $this->actingAs($user)->get($url)
                ->assertOk()
                ->assertSee('data-theme-choice="dark"', false)
                ->assertSee('data-bs-theme="dark"', false)
                ->assertSee('css/theme-dark.css', false);
        }
    }

    public function test_the_system_theme_is_left_to_the_browser(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('data-theme-choice="system"', false)
            ->assertDontSee('data-bs-theme=', false);
    }

    public function test_guests_follow_their_device_by_default(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-theme-choice="system"', false)
            ->assertDontSee('data-bs-theme=', false)
            ->assertSee('css/theme-dark.css', false)
            ->assertSee('js/theme.js', false)
            ->assertSee('data-theme-icon', false);
    }

    public function test_guests_get_the_theme_this_browser_last_used(): void
    {
        $this->withUnencryptedCookie(ThemePreference::COOKIE, 'dark')
            ->get(route('home'))
            ->assertOk()
            ->assertSee('data-theme-choice="dark"', false)
            ->assertSee('data-bs-theme="dark"', false);
    }

    public function test_an_unknown_cookie_value_falls_back_to_the_device_setting(): void
    {
        $this->withUnencryptedCookie(ThemePreference::COOKIE, 'purple')
            ->get(route('home'))
            ->assertOk()
            ->assertSee('data-theme-choice="system"', false);
    }

    public function test_the_account_setting_wins_over_the_browser_cookie(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->forceFill(['theme' => ThemePreference::Light])->save();

        $this->actingAs($user)->withUnencryptedCookie(ThemePreference::COOKIE, 'dark')
            ->get(route('home'))
            ->assertSee('data-bs-theme="light"', false)
            ->assertDontSee('data-theme-icon', false);
    }

    public function test_the_admin_panel_has_no_theme_switch(): void
    {
        $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
        $admin->forceFill(['theme' => ThemePreference::Dark])->save();

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('data-bs-theme="dark"', false)
            ->assertDontSee('js/theme.js', false);
    }
}
