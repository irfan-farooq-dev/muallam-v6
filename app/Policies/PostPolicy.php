<?php

namespace App\Policies;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\User;
use App\Services\Course\LinkedPostAccess;

class PostPolicy
{
    /**
     * Writing needs a verified email address.
     */
    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail();
    }

    /**
     * Published posts are public once their publish time has passed.
     * Drafts, scheduled, private and restricted posts are for their author and admins; private and restricted posts
     * linked in a course are also readable by its approved students (invited readers of restricted posts get in
     * through PostAccessController).
     */
    public function view(?User $user, Post $post): bool
    {
        if ($post->status === PostStatus::Published && ! $post->isScheduled() && $post->published_at !== null) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        if ($this->ownsOrAdministers($user, $post)) {
            return true;
        }

        // Approved students of a course that links this (private or restricted) post as reading.
        return $post->status !== PostStatus::Draft && app(LinkedPostAccess::class)->studentCanRead($user, $post);
    }

    /**
     * Readers can like live public posts, but not their own.
     */
    public function like(User $user, Post $post): bool
    {
        return $post->user_id !== $user->getKey()
            && Post::publiclyVisible()->whereKey($post->getKey())->exists();
    }

    public function update(User $user, Post $post): bool
    {
        return $this->ownsOrAdministers($user, $post);
    }

    public function delete(User $user, Post $post): bool
    {
        return $this->ownsOrAdministers($user, $post);
    }

    /**
     * Only the author marks an admin's changes to their post as reviewed.
     */
    public function reviewAdminEdits(User $user, Post $post): bool
    {
        return $post->user_id === $user->getKey();
    }

    private function ownsOrAdministers(User $user, Post $post): bool
    {
        return $post->user_id === $user->getKey() || $user->isAdmin();
    }
}
