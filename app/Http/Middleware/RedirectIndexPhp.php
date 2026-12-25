<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * /index.php/courses opens the same page as /courses, and every link on it would keep "index.php". Visitors and
 * search engines are sent to the clean address for good.
 */
class RedirectIndexPhp
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // A signed link (e.g. "verify your email") made on an index.php page is only valid at that exact address.
        if ($request->getBaseUrl() !== '/index.php' || ! $request->isMethodSafe() || $request->query->has('signature')) {
            return $next($request);
        }

        $query = (string) $request->server('QUERY_STRING');

        // The host is included, so "/index.php//example.com" can't lead to another site.
        return redirect()->away(
            $request->getSchemeAndHttpHost().'/'.ltrim($request->getPathInfo(), '/').($query !== '' ? '?'.$query : ''),
            301,
        );
    }
}
