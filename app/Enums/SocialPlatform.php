<?php

namespace App\Enums;

/**
 * Profile links a member can add under their bio. Each platform has a pattern its links must match, so a
 * "LinkedIn" link really is a LinkedIn profile. Patterns are written without delimiters and used case-insensitively
 * by both PHP (UpdateProfileRequest) and the profile page's JavaScript, against a link that starts with https://.
 */
enum SocialPlatform: string
{
    case LinkedIn = 'linkedin';
    case GitHub = 'github';
    case X = 'x';
    case Facebook = 'facebook';
    case Instagram = 'instagram';
    case YouTube = 'youtube';
    case GoogleScholar = 'google_scholar';
    case ResearchGate = 'researchgate';
    case Orcid = 'orcid';
    case TikTok = 'tiktok';
    case Website = 'website';

    public function label(): string
    {
        return match ($this) {
            self::LinkedIn => 'LinkedIn',
            self::GitHub => 'GitHub',
            self::X => 'X (Twitter)',
            self::Facebook => 'Facebook',
            self::Instagram => 'Instagram',
            self::YouTube => 'YouTube',
            self::GoogleScholar => 'Google Scholar',
            self::ResearchGate => 'ResearchGate',
            self::Orcid => 'ORCID',
            self::TikTok => 'TikTok',
            self::Website => 'Website',
        };
    }

    /**
     * "a" or "an", by how the name is said: "an ORCID link", "an X (Twitter) link", "a LinkedIn link".
     */
    public function article(): string
    {
        return in_array($this, [self::Orcid, self::X, self::Instagram], true) ? 'an' : 'a';
    }

    /**
     * Bootstrap Icons class.
     */
    public function icon(): string
    {
        return match ($this) {
            self::LinkedIn => 'bi-linkedin',
            self::GitHub => 'bi-github',
            self::X => 'bi-twitter-x',
            self::Facebook => 'bi-facebook',
            self::Instagram => 'bi-instagram',
            self::YouTube => 'bi-youtube',
            self::GoogleScholar => 'bi-mortarboard',
            self::ResearchGate => 'bi-journal-bookmark',
            self::Orcid => 'bi-person-vcard',
            self::TikTok => 'bi-tiktok',
            self::Website => 'bi-globe2',
        };
    }

    /**
     * Shown as the input's placeholder and in the error message.
     */
    public function example(): string
    {
        return match ($this) {
            self::LinkedIn => 'linkedin.com/in/your-name',
            self::GitHub => 'github.com/your-username',
            self::X => 'x.com/your_handle',
            self::Facebook => 'facebook.com/your.page',
            self::Instagram => 'instagram.com/your.name',
            self::YouTube => 'youtube.com/@your-channel',
            self::GoogleScholar => 'scholar.google.com/citations?user=AbCdEfGhIjKl',
            self::ResearchGate => 'researchgate.net/profile/Your-Name',
            self::Orcid => 'orcid.org/0000-0002-1825-0097',
            self::TikTok => 'tiktok.com/@your.name',
            self::Website => 'your-site.com',
        };
    }

    /**
     * Regular expression (no delimiters, case-insensitive) for a link that already starts with https://.
     * Website accepts any https address with a domain.
     */
    public function pattern(): string
    {
        return match ($this) {
            self::LinkedIn => '^https://([a-z]{2,3}\.)?(www\.)?linkedin\.com/(in|company|school)/[A-Za-z0-9_%.-]{2,100}/?$',
            self::GitHub => '^https://(www\.)?github\.com/[A-Za-z0-9](-?[A-Za-z0-9]){0,38}/?$',
            self::X => '^https://(www\.)?(x|twitter)\.com/[A-Za-z0-9_]{1,15}/?$',
            self::Facebook => '^https://(www\.|m\.)?(facebook|fb)\.com/(profile\.php\?id=[0-9]{5,20}|[A-Za-z0-9.-]{3,80})/?$',
            self::Instagram => '^https://(www\.)?instagram\.com/[A-Za-z0-9._]{1,30}/?$',
            self::YouTube => '^https://(www\.|m\.)?youtube\.com/(@[A-Za-z0-9._-]{3,30}|c/[A-Za-z0-9._-]{1,100}|channel/[A-Za-z0-9_-]{24}|user/[A-Za-z0-9._-]{1,100})/?$',
            self::GoogleScholar => '^https://scholar\.google\.[a-z]{2,3}(\.[a-z]{2})?/citations\?([A-Za-z0-9_=-]+&)*user=[A-Za-z0-9_-]{12}(&[A-Za-z0-9_=-]+)*$',
            self::ResearchGate => '^https://(www\.)?researchgate\.net/profile/[A-Za-z0-9_-]{2,100}/?$',
            self::Orcid => '^https://orcid\.org/[0-9]{4}-[0-9]{4}-[0-9]{4}-[0-9]{3}[0-9X]/?$',
            self::TikTok => '^https://(www\.)?tiktok\.com/@[A-Za-z0-9._]{2,24}/?$',
            self::Website => '^https://[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}(:[0-9]{2,5})?(/[^\s]*)?$',
        };
    }

    public function matches(string $url): bool
    {
        return preg_match('#'.$this->pattern().'#i', $url) === 1;
    }

    /**
     * "linkedin.com/in/x" or "http://linkedin.com/in/x" → "https://linkedin.com/in/x".
     */
    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '') {
            return '';
        }

        return 'https://'.preg_replace('#^(https?:)?//#i', '', $url);
    }
}
