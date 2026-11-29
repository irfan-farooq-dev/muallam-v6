{{--
    Light / dark / system buttons for the signed-in member's theme (header menu and Profile page).
    With JavaScript (public/js/theme.js) a click switches at once and saves in the background;
    without it the form posts normally.
--}}
@php
    $currentTheme = auth()->user()->theme ?? \App\Enums\ThemePreference::System;
@endphp
<form method="POST" action="{{ route('profile.theme.update') }}" {{ $attributes->class('theme-choices') }} role="group" aria-label="Theme">
    @csrf
    @method('PATCH')
    @foreach (\App\Enums\ThemePreference::cases() as $themeOption)
        <button type="submit" name="theme" value="{{ $themeOption->value }}" data-theme-choice="{{ $themeOption->value }}"
                @class(['theme-choice', 'active' => $currentTheme === $themeOption])
                aria-pressed="{{ $currentTheme === $themeOption ? 'true' : 'false' }}">
            <i class="bi {{ $themeOption->icon() }}" aria-hidden="true"></i><span>{{ $themeOption->label() }}</span>
        </button>
    @endforeach
</form>
