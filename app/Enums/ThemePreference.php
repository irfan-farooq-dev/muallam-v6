<?php

namespace App\Enums;

use Illuminate\Http\Request;

/**
 * The colour theme for the site (not the admin panel). "System" follows the device's light/dark setting.
 * Members keep it on their account; the browser also remembers the last one in a plain cookie,
 * so guests (and members after signing out) see the same look on that device.
 */
enum ThemePreference: string
{
    /**
     * Not encrypted (see bootstrap/app.php): public/js/theme.js reads and writes it.
     */
    public const COOKIE = 'muallam_theme';

    case Light = 'light';
    case Dark = 'dark';
    case System = 'system';

    /**
     * The signed-in member's choice, else this browser's last one, else the device setting.
     */
    public static function forRequest(Request $request): self
    {
        $cookie = $request->cookie(self::COOKIE);

        return $request->user()?->theme
            ?? (is_string($cookie) ? self::tryFrom($cookie) : null)
            ?? self::System;
    }

    public function label(): string
    {
        return match ($this) {
            self::Light => 'Light',
            self::Dark => 'Dark',
            self::System => 'System',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Light => 'bi-sun',
            self::Dark => 'bi-moon-stars',
            self::System => 'bi-circle-half',
        };
    }
}
