<?php

namespace App\Http\Controllers\Posts;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostShareClick;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Notes that a share button on a public post was used, once per button and visit.
 */
class PostShareClickController extends Controller
{
    public function __invoke(Request $request, Post $post): Response
    {
        abort_unless(Post::publiclyVisible()->whereKey($post->getKey())->exists(), 404);

        $channel = $request->validate(['channel' => ['required', 'string', Rule::in(array_keys(PostShareClick::CHANNELS))]])['channel'];
        $key = $post->getKey().':'.$channel;
        $shared = $request->session()->get('shared_posts', []);

        if (! in_array($key, $shared, true)) {
            PostShareClick::create(['post_id' => $post->getKey(), 'channel' => $channel, 'shared_at' => now()]);
            $request->session()->put('shared_posts', [...$shared, $key]);
        }

        return response()->noContent();
    }
}
