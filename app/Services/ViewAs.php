<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * An admin looking at the site as a member ("View as"), to check what that member sees. The session is signed in as
 * the member and remembers the admin; ViewAsMember keeps it read-only, so nothing is done in the member's name.
 */
class ViewAs
{
    private const SESSION_ADMIN = 'view_as.admin_id';

    private const SESSION_RETURN = 'view_as.return_to';

    public static function isActive(Request $request): bool
    {
        return $request->hasSession() && $request->session()->has(self::SESSION_ADMIN);
    }

    /**
     * Other admins and deactivated accounts can't be viewed.
     */
    public static function canView(User $admin, User $member): bool
    {
        return $admin->isAdmin() && $member->is_active && ! $member->isAdmin() && ! $member->is($admin);
    }

    /**
     * Starts with a new session, so nothing the admin unlocked (posts, course codes) carries over.
     */
    public function start(Request $request, User $member): void
    {
        /** @var User $admin */
        $admin = $request->user();
        $returnTo = url()->previous(route('admin.users.index'));

        $request->session()->invalidate();
        Auth::guard('web')->login($member);
        $request->session()->put(self::SESSION_ADMIN, $admin->getKey());
        $request->session()->put(self::SESSION_RETURN, $returnTo);

        Log::info('Admin started viewing the site as a member.', ['admin_id' => $admin->getKey(), 'user_id' => $member->getKey()]);
    }

    /**
     * The admin of this session, or null once they are no longer an active admin.
     */
    public function admin(Request $request): ?User
    {
        $admin = User::query()->find($request->session()->get(self::SESSION_ADMIN));

        return $admin !== null && $admin->isAdmin() && $admin->is_active ? $admin : null;
    }

    /**
     * Signs the admin back in and returns the page they came from; without a valid admin, signs out.
     */
    public function stop(Request $request): string
    {
        $admin = $this->admin($request);
        $returnTo = (string) $request->session()->get(self::SESSION_RETURN, route('admin.users.index'));
        $memberId = $request->user()?->getKey();

        $request->session()->invalidate();

        if ($admin === null) {
            $request->session()->regenerateToken();

            return route('login');
        }

        Auth::guard('web')->login($admin);
        Log::info('Admin stopped viewing the site as a member.', ['admin_id' => $admin->getKey(), 'user_id' => $memberId]);

        return $returnTo;
    }
}
