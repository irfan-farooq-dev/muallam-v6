<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One use of a public post's share buttons (Admin > Views): which button and when, not by whom. Whether the message
 * was then really sent can't be known. Invitations to restricted posts are PostShare; links with a code PostShareLink.
 */
#[Fillable(['post_id', 'channel', 'shared_at'])]
class PostShareClick extends Model
{
    /**
     * @var array<string, string>
     */
    public const CHANNELS = [
        'facebook' => 'Facebook',
        'whatsapp' => 'WhatsApp',
        'linkedin' => 'LinkedIn',
        'x' => 'X',
        'telegram' => 'Telegram',
        'email' => 'Email',
        'copy' => 'Link copied',
        'device' => "The phone's share menu",
    ];

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'shared_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
