<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | The proxies in front of the app whose `X-Forwarded-*` headers are trusted: a load balancer, a CDN such as
    | Cloudflare, or any proxy that terminates HTTPS. Laravel's `TrustProxies` middleware reads this value. Set
    | TRUSTED_PROXIES to their IPs or CIDR ranges, separated by commas, or to `*` to trust every proxy when the app
    | can only be reached through one.
    |
    | Behind a proxy that isn't trusted, every client has the proxy's IP, so each per-IP rate limit becomes one bucket
    | shared by everybody, and the app sees HTTP instead of HTTPS, so it sends no `Strict-Transport-Security`.
    |
    | The default, `null`, trusts no proxy: the web server on the machine answers clients itself, and a client can't
    | forge its IP with an `X-Forwarded-For` header.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
