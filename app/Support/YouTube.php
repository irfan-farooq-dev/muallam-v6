<?php

namespace App\Support;

/**
 * Reads the video ID out of the YouTube links instructors paste (watch, youtu.be, shorts, live, embed),
 * so lessons can be embedded through youtube-nocookie.com. Unlisted videos work; private ones do not.
 */
final class YouTube
{
    private const HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtu.be', 'www.youtube-nocookie.com', 'youtube-nocookie.com'];

    public static function videoId(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $parts = parse_url(trim($url));
        $host = strtolower($parts['host'] ?? '');

        if (! in_array($host, self::HOSTS, true)) {
            return null;
        }

        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        $candidate = match (true) {
            $host === 'youtu.be' => ltrim($path, '/'),
            $path === '/watch' => $query['v'] ?? null,
            default => preg_match('#^/(?:embed|shorts|live|v)/([^/?]+)#', $path, $matches) === 1 ? $matches[1] : null,
        };

        return is_string($candidate) && preg_match('/^[A-Za-z0-9_-]{11}$/', $candidate) === 1 ? $candidate : null;
    }

    /**
     * The privacy-enhanced embed address (no cookies until the student plays the video).
     */
    public static function embedUrl(?string $url): ?string
    {
        $id = self::videoId($url);

        return $id === null ? null : "https://www.youtube-nocookie.com/embed/{$id}?rel=0&modestbranding=1";
    }
}
