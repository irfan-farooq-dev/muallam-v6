<?php

namespace Tests\Unit;

use App\Support\YouTube;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class YouTubeTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function links(): array
    {
        return [
            'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=42s', 'dQw4w9WgXcQ'],
            'short link' => ['https://youtu.be/dQw4w9WgXcQ?si=abc', 'dQw4w9WgXcQ'],
            'shorts' => ['https://youtube.com/shorts/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
            'embed' => ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
            'mobile' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
            'other site' => ['https://vimeo.com/123456789', null],
            'look-alike host' => ['https://youtube.com.evil.test/watch?v=dQw4w9WgXcQ', null],
            'channel page' => ['https://www.youtube.com/@muallam', null],
            'bad id' => ['https://youtu.be/short', null],
        ];
    }

    #[DataProvider('links')]
    public function test_it_reads_the_video_id_from_youtube_links_only(string $url, ?string $expected): void
    {
        $this->assertSame($expected, YouTube::videoId($url));
    }

    public function test_the_embed_uses_the_privacy_enhanced_host(): void
    {
        $this->assertStringStartsWith('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', (string) YouTube::embedUrl('https://youtu.be/dQw4w9WgXcQ'));
        $this->assertNull(YouTube::embedUrl(null));
    }
}
