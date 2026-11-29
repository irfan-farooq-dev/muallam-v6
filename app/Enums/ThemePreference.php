<?php

namespace App\Enums;

/**
 * A member's colour theme for the site (not the admin panel). "System" follows the device's light/dark setting.
 */
enum ThemePreference: string
{
    case Light = 'light';
    case Dark = 'dark';
    case System = 'system';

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
