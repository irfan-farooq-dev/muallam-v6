<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The site a visitor came from: "Facebook", "Google", or the site's address. Null when the browser doesn't say, as
 * with a typed address or a link opened from WhatsApp or an email, and for links within this site.
 */
final class VisitSource
{
    /**
     * @var array<string, string> pattern for the address => name
     */
    private const SITES = [
        '/(^|\.)(facebook\.com|fb\.com|fb\.me|messenger\.com)$|^com\.facebook\./' => 'Facebook',
        '/(^|\.)instagram\.com$|^com\.instagram\./' => 'Instagram',
        '/(^|\.)(whatsapp\.com|wa\.me)$|^com\.whatsapp/' => 'WhatsApp',
        '/(^|\.)(linkedin\.com|lnkd\.in)$|^com\.linkedin\./' => 'LinkedIn',
        '/(^|\.)(x\.com|twitter\.com|t\.co)$|^com\.twitter\./' => 'X',
        '/(^|\.)(t\.me|telegram\.org)$|^org\.telegram\./' => 'Telegram',
        '/(^|\.)google\.[a-z.]+$|^com\.google\./' => 'Google',
        '/(^|\.)bing\.com$/' => 'Bing',
    ];

    public static function of(Request $request): ?string
    {
        // Facebook adds this to every link opened from it, also when the browser hides where it came from.
        if ($request->query->has('fbclid')) {
            return 'Facebook';
        }

        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = preg_replace('/^www\./', '', mb_strtolower($host));

        if ($host === preg_replace('/^www\./', '', mb_strtolower($request->getHost()))) {
            return null;
        }

        foreach (self::SITES as $pattern => $name) {
            if (preg_match($pattern, $host) === 1) {
                return $name;
            }
        }

        return mb_substr(mb_scrub($host), 0, 100);
    }
}
