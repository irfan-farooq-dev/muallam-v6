<?php

namespace App\Models;

use Database\Factories\PostShareLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A link to a private or restricted post that opens with a code (for sharing on WhatsApp, Facebook, ...).
 * See App\Services\ShareLinks.
 */
#[Fillable(['channel', 'recipient', 'expires_at'])]
#[Hidden(['token', 'code'])]
class PostShareLink extends Model
{
    /** @use HasFactory<PostShareLinkFactory> */
    use HasFactory;

    public const CHANNELS = ['whatsapp' => 'WhatsApp', 'facebook' => 'Facebook', 'other' => 'Other'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'code' => 'encrypted',
            'expires_at' => 'datetime',
            'extension_requested_at' => 'datetime',
            'last_used_at' => 'datetime',
            'views_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function url(): string
    {
        return route('share-links.show', $this->token);
    }

    /**
     * "Ali (WhatsApp +92 300 1234567)", or just the channel, or "Link".
     */
    public function label(): string
    {
        $channel = self::CHANNELS[$this->channel] ?? null;

        return match (true) {
            $channel !== null && $this->recipient !== null => "{$channel}: {$this->recipient}",
            $channel !== null => $channel,
            $this->recipient !== null => $this->recipient,
            default => 'Link',
        };
    }

    /**
     * A WhatsApp chat with the recipient's number and the link ready to send (or a general share without a number).
     */
    public function whatsappUrl(): string
    {
        $text = rawurlencode("{$this->post->title}\n{$this->url()}");
        $number = $this->channel === 'whatsapp' ? preg_replace('/\D+/', '', (string) $this->recipient) : '';

        return $number !== '' ? "https://wa.me/{$number}?text={$text}" : "https://wa.me/?text={$text}";
    }
}
