<?php

namespace App\Http\Controllers\Posts;

use App\Http\Controllers\Controller;
use App\Services\Notifier;
use App\Services\ShareLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Opening a shared private post: /s/{token} asks for the code; an expired link offers to ask the owner for more time.
 * Unknown links and posts that are no longer private or restricted show "not found".
 */
class ShareLinkAccessController extends Controller
{
    public function __construct(private ShareLinks $links) {}

    public function show(Request $request, string $token): View|RedirectResponse
    {
        $link = $this->links->find($token);
        abort_unless($link !== null && ShareLinks::canShare($link->post), 404);

        if (! $link->isExpired() && $this->links->hasAccess($request, $link->post)) {
            return redirect()->route('posts.show', $link->post);
        }

        return view('posts.share-link', ['link' => $link]);
    }

    public function unlock(Request $request, string $token): RedirectResponse
    {
        $link = $this->links->find($token);
        abort_unless($link !== null && ShareLinks::canShare($link->post) && ! $link->isExpired(), 404);

        $request->validateWithBag('code', ['code' => ['required', 'string', 'max:20']], ['code.required' => 'Enter the code you were given.']);

        if (! $this->links->codeMatches($link, (string) $request->input('code'))) {
            return back()->withErrors(['code' => 'That code is not right. Ask '.$link->post->user->name.' for it.'], 'code');
        }

        $this->links->unlock($request, $link);

        return redirect()->route('posts.show', $link->post);
    }

    /**
     * An expired link's reader asks the owner to extend it.
     */
    public function requestMoreTime(Request $request, string $token, Notifier $notifier): RedirectResponse
    {
        $link = $this->links->find($token);
        abort_unless($link !== null && ShareLinks::canShare($link->post) && $link->isExpired(), 404);

        $validated = $request->validateWithBag('extension', ['message' => ['nullable', 'string', 'max:500']]);

        if ($link->extension_requested_at === null) {
            $link->forceFill(['extension_requested_at' => now(), 'extension_message' => trim((string) ($validated['message'] ?? '')) ?: null])->save();
            $notifier->shareLinkExtensionRequested($link);
        }

        return back()->with('success', $link->post->user->name.' was asked to give the link more time. Try the link again later.');
    }
}
