<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Add the HTTP security headers that matter for a JSON API to every response, errors included.
 *
 * - `X-Content-Type-Options: nosniff`: browsers keep the declared JSON type instead of guessing an HTML or script one.
 * - `Referrer-Policy: no-referrer`: a link followed from a response never sends its URL, which may hold a signature.
 * - `X-Frame-Options: DENY`: no response, the API docs page included, can be framed by another site.
 * - `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'`: a response opened in a browser can't load
 *   or run anything. The API docs page is HTML that loads its scripts from a CDN, so HTML responses don't get it.
 * - `Strict-Transport-Security`: over HTTPS only, browsers keep using HTTPS for a year. Subdomains are left out:
 *   that is a decision for the whole domain.
 *
 * `Permissions-Policy` is left out: it restricts browser features (camera, location, …) that scripts would use, and
 * the CSP already stops every script.
 */
final class AddSecurityHeaders
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Frame-Options', 'DENY');

        if (! Str::contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
