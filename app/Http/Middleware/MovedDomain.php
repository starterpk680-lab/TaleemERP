<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Moving to a new domain without breaking anyone:
 *  - every API reply carries X-Taleem-Base-Url (the address in APP_URL). The apps compare it with the
 *    address they used and, when it differs, switch to the new one for good;
 *  - a web page opened on an old address (OLD_APP_URLS), or on www. of the current one, is sent to the
 *    same page on the official address with a permanent (301) redirect, which search engines follow.
 *    App calls on the old address keep working, so apps that have not switched yet are not cut off.
 */
class MovedDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        $base = rtrim((string) config('app.url'), '/');
        $home = parse_url($base, PHP_URL_HOST);
        $host = $request->getHost();
        // Old domain, or another name for this one (www.taleemerp.net): one address for visitors and Google.
        $onOld = $home && $host !== $home && ($this->isOld($host) || str_ends_with($host, '.'.$home));

        if ($onOld && $request->isMethodSafe() && ! $request->is('api/*') && ! $request->is('up', 'warm', 'downloads/*')) {
            return redirect()->away($base.$request->getRequestUri(), 301);
        }

        $response = $next($request);
        if ($request->is('api/*') || $request->is('downloads/*')) {
            $response->headers->set('X-Taleem-Base-Url', $base.'/');
        }

        return $response;
    }

    private function isOld(string $host): bool
    {
        foreach (config('app.old_urls', []) as $u) {
            $h = parse_url($u, PHP_URL_HOST);
            if ($h && ($host === $h || str_ends_with($host, '.'.$h))) {
                return true;
            }
        }

        return false;
    }
}
