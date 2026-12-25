<?php

namespace App\Http\Middleware;

use App\Services\ViewAs;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * While an admin views the site as a member, nothing is saved: forms are refused, and whatever a page writes when it
 * is opened (lesson progress, "last seen", read notifications) is rolled back.
 */
class ViewAsMember
{
    private const REFUSED = "You're viewing the site as this member, so nothing can be changed. Go back to your own account first.";

    public function __construct(private ViewAs $viewAs) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! ViewAs::isActive($request) || $request->routeIs('view-as.stop', 'logout')) {
            return $next($request);
        }

        if ($this->viewAs->admin($request) === null) {
            return redirect($this->viewAs->stop($request));
        }

        if (! $request->isMethodSafe()) {
            return $request->expectsJson()
                ? response()->json(['message' => self::REFUSED], 403)
                : back()->with('error', self::REFUSED);
        }

        DB::beginTransaction();

        try {
            return $next($request);
        } finally {
            DB::rollBack();
        }
    }
}
