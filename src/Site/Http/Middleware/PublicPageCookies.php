<?php

namespace Overlook\Foundation\Site\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets the edge cache a live site's public pages.
 *
 * Laravel Cloud's edge will not cache a response that sets a cookie, and the
 * web group sets two on every page (the session and XSRF-TOKEN) for a visitor
 * who has never logged in to anything. So a first visit, which carries no
 * cookie, is answered without one, and its HTML may be held at the edge for a
 * few minutes. A visitor who already has a cookie (someone who posted the
 * form and got a session back) is served as Laravel would serve them.
 *
 * The estimate form is posted without a session to hold a CSRF token, which is
 * why the provider exempts the configured public forms from that check.
 *
 * Global rather than in the web group, so it sees the response after the
 * session and cookie middleware have added theirs.
 */
class PublicPageCookies
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->applies($request, $response)) {
            return $response;
        }

        $response->headers->remove('Set-Cookie');

        $seconds = (int) config('foundation.site.edge_cache_seconds', 0);

        if ($seconds > 0 && ! $request->hasHeader('X-Inertia') && str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->headers->set('Cache-Control', "public, max-age=0, s-maxage={$seconds}");
        }

        return $response;
    }

    private function applies(Request $request, Response $response): bool
    {
        return app()->isProduction()
            && ! config('foundation.site.preview')
            && $request->isMethodCacheable()
            && $response->getStatusCode() === 200
            && $request->cookies->count() === 0;
    }
}
