<?php

namespace App\Services;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\PostShareLink;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Share links for private and restricted posts: anyone with the link and its code can read the post (remembered
 * for this browser session) until the link expires or the owner turns it off.
 */
class ShareLinks
{
    private const SESSION_KEY = 'share_links_unlocked';

    public const CODE_MIN = 4;

    public const CODE_MAX = 8;

    /**
     * Posts a share link can open.
     */
    public static function canShare(Post $post): bool
    {
        return in_array($post->status, [PostStatus::Private, PostStatus::Restricted], true);
    }

    public function create(Post $post, string $code, ?string $channel, ?string $recipient, mixed $expiresAt): PostShareLink
    {
        $link = new PostShareLink(['channel' => $channel, 'recipient' => $recipient, 'expires_at' => $expiresAt]);
        $link->forceFill(['token' => Str::random(40), 'code' => $code]);
        $post->shareLinks()->save($link);

        return $link;
    }

    /**
     * A random code of the minimum length, e.g. "4821".
     */
    public function randomCode(int $length = self::CODE_MIN): string
    {
        return str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }

    public function find(string $token): ?PostShareLink
    {
        return PostShareLink::with('post.user')->where('token', $token)->first();
    }

    /**
     * Compares in constant time, so the code can't be guessed from response timing.
     */
    public function codeMatches(PostShareLink $link, string $code): bool
    {
        return hash_equals((string) $link->code, trim($code));
    }

    public function unlock(Request $request, PostShareLink $link): void
    {
        $request->session()->put(self::SESSION_KEY.'.'.$link->post_id, $link->getKey());
        $link->forceFill(['views_count' => $link->views_count + 1, 'last_used_at' => now()])->save();
    }

    /**
     * Whether this browser opened the post with a link that still works (not expired, not deleted, post still private).
     */
    public function hasAccess(Request $request, Post $post): bool
    {
        $linkId = $request->session()->get(self::SESSION_KEY.'.'.$post->getKey());

        if ($linkId === null || ! self::canShare($post)) {
            return false;
        }

        $link = $post->shareLinks()->find($linkId);

        return $link !== null && ! $link->isExpired();
    }
}
