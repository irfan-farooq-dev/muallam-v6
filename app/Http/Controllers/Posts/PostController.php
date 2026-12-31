<?php

namespace App\Http\Controllers\Posts;

use App\Http\Controllers\Controller;
use App\Jobs\LogPostView;
use App\Models\Post;
use App\Models\Setting;
use App\Services\PostComments;
use App\Services\PostLikes;
use App\Services\PostSharing;
use App\Services\ShareLinks;
use App\Services\ViewAs;
use App\Support\VisitSource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The public post page.
 */
class PostController extends Controller
{
    private const RELATED_POSTS = 3;

    public function show(Request $request, Post $post, PostLikes $likes, PostComments $comments, PostSharing $sharing): View
    {
        // Invited readers of a restricted post get in through the invite link and password (PostAccessController).
        // Readers with a share link and its code get in through ShareLinkAccessController.
        $isInvitedReader = ! Gate::allows('view', $post)
            && ($sharing->hasAccess($request, $post) || app(ShareLinks::class)->hasAccess($request, $post));

        // Hidden posts look like they do not exist to anyone who may not see them.
        abort_unless(Gate::allows('view', $post) || $isInvitedReader, 404);

        $post->load(['user', 'category']);
        $isPublic = Post::publiclyVisible()->whereKey($post->getKey())->exists();

        if ($isPublic) {
            $this->countView($request, $post);
        }

        return view('posts.show', [
            'post' => $post,
            'isPublic' => $isPublic,
            'isInvitedReader' => $isInvitedReader,
            'structuredData' => $isPublic ? $this->structuredData($post) : null,
            'likedByMe' => $likes->likes($request->user(), $post),
            'comments' => $isPublic ? $comments->thread($post, Gate::allows('update', $post)) : collect(),
            'related' => $this->related($post),
            'moreFromAuthor' => $this->moreFromAuthor($post),
        ]);
    }

    /**
     * schema.org BlogPosting data that search engines read from the post page.
     *
     * @return array<string, mixed>
     */
    private function structuredData(Post $post): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => Str::limit($post->title, 110, ''),
            'description' => Str::limit($post->summary ?: strip_tags($post->body), 155),
            'image' => $post->featuredImageUrl() ?: asset('img/og-default.png'),
            'datePublished' => $post->published_at->toIso8601String(),
            'dateModified' => $post->updated_at->toIso8601String(),
            'author' => ['@type' => 'Person', 'name' => $post->user->name, 'url' => route('users.posts', $post->user->slug)],
            'publisher' => [
                '@type' => 'Organization',
                'name' => config('app.name'),
                'logo' => ['@type' => 'ImageObject', 'url' => asset('frontend/img/apple-touch-icon.png')],
            ],
            'mainEntityOfPage' => route('posts.show', $post),
            'articleSection' => $post->category?->name,
        ]);
    }

    /**
     * Search engines and scrapers. Every real browser says which languages its user reads; many scrapers don't.
     */
    private function isBot(Request $request): bool
    {
        $agent = (string) $request->userAgent();

        return $agent === '' || (string) $request->headers->get('Accept-Language') === '' || preg_match((string) config('muallam.bot_user_agents'), $agent) === 1;
    }

    /**
     * One view per visitor session; authors reading their own post, and admins viewing as a member, are not counted.
     * While admins have view logging on, the view is also logged with the visitor's country (after the page is sent).
     */
    private function countView(Request $request, Post $post): void
    {
        if ($request->user()?->is($post->user) || ViewAs::isActive($request)) {
            return;
        }

        $viewed = $request->session()->get('viewed_posts', []);

        if (in_array($post->getKey(), $viewed, true)) {
            return;
        }

        // Query-builder increment, so the post's "updated" time is not touched.
        Post::whereKey($post->getKey())->toBase()->increment('views_count');
        $post->views_count++;

        if (Setting::enabled(Setting::LOG_VIEW_COUNTRIES) && ! $this->isBot($request)) {
            dispatch(new LogPostView($post->getKey(), $request->user()?->getKey(), $request->ip(), now(), VisitSource::of($request)))->afterResponse();
        }

        $request->session()->put('viewed_posts', [...$viewed, $post->getKey()]);
    }

    /**
     * @return Collection<int, Post>
     */
    private function related(Post $post)
    {
        if (! $post->category_id) {
            return Post::query()->whereRaw('1 = 0')->get();
        }

        return Post::publiclyVisible()
            ->whereBelongsTo($post->category)
            ->whereKeyNot($post->getKey())
            ->with('user:id,name,slug,avatar,is_bio_public')
            ->latest('published_at')
            ->take(self::RELATED_POSTS)
            ->get();
    }

    /**
     * @return Collection<int, Post>
     */
    private function moreFromAuthor(Post $post)
    {
        return Post::publiclyVisible()
            ->whereBelongsTo($post->user)
            ->whereKeyNot($post->getKey())
            ->latest('published_at')
            ->take(self::RELATED_POSTS)
            ->get(['id', 'title', 'slug', 'published_at']);
    }
}
