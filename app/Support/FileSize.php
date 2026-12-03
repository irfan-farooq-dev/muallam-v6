<?php

namespace App\Support;

/**
 * Human-readable file sizes ("512 B", "1.5 MB").
 * Laravel's Number::fileSize() needs PHP's intl extension, which is not installed on every host
 * (dev.muallam.com has none), so pages showing a file size would fail there with a 500.
 */
final class FileSize
{
    private const UNITS = ['B', 'KB', 'MB', 'GB', 'TB'];

    public static function readable(int $bytes, int $precision = 1): string
    {
        $size = max(0, $bytes);
        $unit = 0;

        while ($size >= 1024 && $unit < count(self::UNITS) - 1) {
            $size /= 1024;
            $unit++;
        }

        $decimals = $unit === 0 ? 0 : $precision;

        return number_format($size, $decimals).' '.self::UNITS[$unit];
    }
}
