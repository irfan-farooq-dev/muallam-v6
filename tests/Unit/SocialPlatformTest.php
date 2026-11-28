<?php

namespace Tests\Unit;

use App\Enums\SocialPlatform;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SocialPlatformTest extends TestCase
{
    /**
     * @return array<string, array{SocialPlatform, string}>
     */
    public static function validLinks(): array
    {
        return [
            'linkedin person' => [SocialPlatform::LinkedIn, 'https://www.linkedin.com/in/irfan-farooq/'],
            'linkedin company' => [SocialPlatform::LinkedIn, 'https://linkedin.com/company/muallam'],
            'linkedin country' => [SocialPlatform::LinkedIn, 'https://pk.linkedin.com/in/irfan-farooq'],
            'github' => [SocialPlatform::GitHub, 'https://github.com/irfan-farooq'],
            'x' => [SocialPlatform::X, 'https://x.com/muallam_com'],
            'twitter' => [SocialPlatform::X, 'https://twitter.com/muallam_com'],
            'facebook page' => [SocialPlatform::Facebook, 'https://www.facebook.com/muallam.page'],
            'facebook profile id' => [SocialPlatform::Facebook, 'https://facebook.com/profile.php?id=100012345678'],
            'instagram' => [SocialPlatform::Instagram, 'https://instagram.com/irfan.farooq_'],
            'youtube handle' => [SocialPlatform::YouTube, 'https://www.youtube.com/@muallam'],
            'youtube channel' => [SocialPlatform::YouTube, 'https://youtube.com/channel/UC1234567890abcdefghijkl'],
            'google scholar' => [SocialPlatform::GoogleScholar, 'https://scholar.google.com/citations?user=AbCdEfGhIjKl&hl=en'],
            'google scholar country' => [SocialPlatform::GoogleScholar, 'https://scholar.google.com.pk/citations?hl=en&user=AbCdEfGhIjKl'],
            'researchgate' => [SocialPlatform::ResearchGate, 'https://www.researchgate.net/profile/Irfan-Farooq'],
            'orcid' => [SocialPlatform::Orcid, 'https://orcid.org/0000-0002-1825-009X'],
            'tiktok' => [SocialPlatform::TikTok, 'https://www.tiktok.com/@irfan.farooq'],
            'website' => [SocialPlatform::Website, 'https://irfan.dev/about?x=1'],
        ];
    }

    #[DataProvider('validLinks')]
    public function test_real_profile_links_match_their_platform(SocialPlatform $platform, string $url): void
    {
        $this->assertTrue($platform->matches($url));
    }

    /**
     * @return array<string, array{SocialPlatform, string}>
     */
    public static function wrongLinks(): array
    {
        return [
            'github link as linkedin' => [SocialPlatform::LinkedIn, 'https://github.com/irfan'],
            'linkedin feed, not a profile' => [SocialPlatform::LinkedIn, 'https://www.linkedin.com/feed/'],
            'look-alike domain' => [SocialPlatform::LinkedIn, 'https://linkedin.com.evil.test/in/irfan'],
            'github repository' => [SocialPlatform::GitHub, 'https://github.com/irfan/muallam'],
            'x handle too long' => [SocialPlatform::X, 'https://x.com/a_very_long_handle_name'],
            'youtube video' => [SocialPlatform::YouTube, 'https://www.youtube.com/watch?v=abc123'],
            'scholar without user' => [SocialPlatform::GoogleScholar, 'https://scholar.google.com/citations?hl=en'],
            'orcid wrong shape' => [SocialPlatform::Orcid, 'https://orcid.org/1234'],
            'website without domain' => [SocialPlatform::Website, 'https://localhost'],
            'script' => [SocialPlatform::Website, 'https://javascript:alert(1)'],
        ];
    }

    #[DataProvider('wrongLinks')]
    public function test_other_links_are_refused(SocialPlatform $platform, string $url): void
    {
        $this->assertFalse($platform->matches($url));
    }

    public function test_links_are_saved_with_https(): void
    {
        $this->assertSame('https://linkedin.com/in/irfan', SocialPlatform::normalizeUrl('  linkedin.com/in/irfan '));
        $this->assertSame('https://github.com/irfan', SocialPlatform::normalizeUrl('http://github.com/irfan'));
        $this->assertSame('https://x.com/muallam', SocialPlatform::normalizeUrl('https://x.com/muallam'));
        $this->assertSame('', SocialPlatform::normalizeUrl('   '));
    }
}
