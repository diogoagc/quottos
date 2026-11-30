<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    /*
     * The API routes have no `/api` prefix (see `bootstrap/app.php`), so the CORS headers go on `/v1` instead of
     * Laravel's default `api/*`. `sanctum/csrf-cookie` is left out: that route isn't registered (see
     * `config/sanctum.php`).
     */
    'paths' => ['v1/*'],

    'allowed_methods' => ['*'],

    /*
     * Comma-separated origins that may call the API from a browser, e.g. "https://quottos.com,https://www.quottos.com".
     * Every origin is allowed by default: the API uses Bearer tokens instead of cookies, so a page on another origin
     * can only send a token it already holds.
     */
    'allowed_origins' => array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', '*'))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    // Let cross-origin clients read the waiting time on a rate-limited response.
    'exposed_headers' => ['Retry-After'],

    /*
     * Changed from Laravel's default (0): browsers remember the answer to a preflight request for an hour, instead of
     * sending one before every request that carries a token or a JSON body.
     */
    'max_age' => 3600,

    'supports_credentials' => false,

];
