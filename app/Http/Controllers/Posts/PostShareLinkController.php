<?php

namespace App\Http\Controllers\Posts;

use App\Http\Controllers\Controller;
use App\Http\Requests\Posts\SaveShareLinkRequest;
use App\Models\Post;
use App\Models\PostShareLink;
use App\Services\ShareLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * The post owner's share links (post editor > "Share with a link"): create, change the expiry, turn off.
 */
class PostShareLinkController extends Controller
{
    public function __construct(private ShareLinks $links) {}

    public function store(SaveShareLinkRequest $request, Post $post): RedirectResponse
    {
        $link = $this->links->create(
            $post,
            $request->validated('code') ?? $this->links->randomCode(),
            $request->validated('channel'),
            $request->validated('recipient'),
            $request->expiresAt(),
        );

        return $this->back($post)->with('success', 'Link created. Send the link and, separately, its code '.$link->code.'.');
    }

    /**
     * New expiry (or none), which also answers a request for more time.
     */
    public function update(SaveShareLinkRequest $request, Post $post, PostShareLink $shareLink): RedirectResponse
    {
        $shareLink->forceFill([
            'expires_at' => $request->expiresAt(),
            'extension_requested_at' => null,
            'extension_message' => null,
        ])->save();

        return $this->back($post)->with('success', $shareLink->expires_at
            ? 'The link now works until '.$shareLink->expires_at->format('j M Y').'.'
            : 'The link no longer expires.');
    }

    public function destroy(Post $post, PostShareLink $shareLink): RedirectResponse
    {
        Gate::authorize('update', $post);
        $shareLink->delete();

        return $this->back($post)->with('success', 'The link was turned off. Anyone who has it can no longer open the post.');
    }

    private function back(Post $post): RedirectResponse
    {
        return redirect()->to(route('posts.edit', $post).'#share-links');
    }
}
