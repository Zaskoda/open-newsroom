<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin pages' protection: the site has no login (home network only), so by default everyone who can reach it may
 * use them, as before. With `engine.admin.allow` (ADMIN_ALLOW) set, only those addresses may; anyone else gets 403.
 * State changes are POSTs with Laravel's CSRF token, like every form on the site.
 */
class AdminOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::allows($request), 403, 'The admin pages are for the home network.');

        return $next($request);
    }

    public static function allows(Request $request): bool
    {
        $allow = config('engine.admin.allow') ?: [];

        return ! $allow || IpUtils::checkIp((string) $request->ip(), $allow);
    }
}
