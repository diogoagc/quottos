<?php

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Dedoc\Scramble\OpenApiVersion;
use Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy;

return [
    /*
     * Which routes to document. String or array form; use Scramble::routes() for custom selection.
     *
     * 'api_path' => [
     *     'include' => 'api',
     *     'exclude' => ['api/internal'],
     * ],
     *
     * Without *, patterns match path segments (api matches api and api/users, not apiary).
     * With *, Str::is is used (e.g. api/v*).
     *
     * One static include → default server is /{include} and paths are stripped (/users).
     * Multiple includes or wildcards → server defaults to / and paths stay full (/api/users).
     * Override with `servers`, or use Scramble::registerApi() for separate bases.
     *
     * Only v1 is documented, so the server is /v1 and the paths start at the resource (/quotes).
     */
    'api_path' => 'v1',

    /*
     * Your API domain. By default, app domain is used. This is also a part of the default API routes
     * matcher, so when implementing your own, make sure you use this config if needed.
     */
    'api_domain' => null,

    /*
     * The path where your OpenAPI specification will be exported.
     */
    'export_path' => 'api.json',

    /*
     * Cache configuration for the generated OpenAPI document.
     *
     * Use `scramble:cache` to warm the cache and `scramble:clear` to invalidate it.
     */
    'cache' => [
        'key' => 'scramble.openapi',
        'store' => 'file',
    ],

    /*
     * OpenAPI version of the resulting document.
     */
    'openapi_version' => OpenApiVersion::V3_1,

    'info' => [
        /*
         * API version.
         */
        'version' => env('API_VERSION', '1.0.0'),

        /*
         * Description rendered on the home page of the API documentation (`/docs/api`).
         */
        'description' => <<<'MARKDOWN'
            Quottos is a quotes API. Users register, then manage their own authors, categories and quotes.

            ## Authentication

            Register or log in to get an access token in the response's `meta.token`, then send it on every other request:

            ```
            Authorization: Bearer <token>
            ```

            Tokens never expire, so there is nothing to refresh: a token works until you revoke it with `POST /auth/logout` (or all of yours with `POST /auth/logout-all`), change or reset your password, or delete your account.

            Registering emails a verification link. Send a `POST` to it, as is, with your token. Until then, the token only works for your account (`/auth/user`), the verification endpoints and logging out: everything else answers 403. `POST /auth/email/verification-notification` sends a new link. The email of an account can't be changed, and an account that never verifies its email is deleted after a few days.

            ## Access

            - Only published content is public: a quote approved by an admin, with an approved author and approved categories. A guest can get a random published quote.
            - Users see their own quotes whatever their status, and the published quotes of others.
            - Authors and categories are private to the user who created them.
            - Only the owner can change their content. Admins can change everything, approve or reject content and manage users.
            - An account can own at most 1000 quotes, authors and categories in total; creating more answers 409.

            ## Moderation

            New and edited quotes, authors and categories are `pending`, at a new `revision`. An admin approves or rejects a pending one with `PUT /{quotes|authors|categories}/{id}/moderation`, sending the `revision` they reviewed. A decision about a revision that was edited since, or about content that isn't pending, answers 409.

            ## Requests and responses

            Send plain JSON with `Accept: application/json`. Responses follow [JSON:API](https://jsonapi.org).

            Lists are paginated with `page` and `per_page` (up to 100). They take `filter[...]`, `sort` (prefix a field with `-` to sort descending) and `include` (comma-separated relationships). A list answers 400 to a filter, sort or include it doesn't allow. Includes are one level deep, and `fields[type]` returns only some attributes of a type, e.g. `fields[authors]=name`.

            Deleting a quote, author or category is permanent. Deleting an account removes it with all of its content.

            ## Errors

            Every error is a JSON:API error document, whatever the `Accept` header: `{"errors": [{"status", "title", "detail"}]}`. A 422 has one error per failed rule, and its `source` names the field: `pointer` for a body field (`/categories/0`), `parameter` for a query parameter (`filter[category]`). Every 404 says `Resource not found.`, whether the resource doesn't exist or you may not see it.

            The API allows 60 requests a minute per user, or per IP for guests. Requests that create, change or delete something with a token also share 30 a minute per user. Some endpoints are stricter:

            - Logging in: 5 a minute per email and IP, 20 a minute per IP, and 50 an hour per email.
            - Registering: 5 a minute and 20 an hour per IP.
            - Asking for a password reset token and using it: 5 a minute per IP, shared.
            - Changing the password and deleting the account: 5 a minute per user, shared.
            - Verifying the email and asking for a new link: 6 a minute and 10 an hour per user, shared.

            Going over a limit answers 429 with a `Retry-After` header.
            MARKDOWN,
    ],

    'ui' => [
        'title' => 'Quottos API',
    ],

    /*
     * Load Scramble's development tools on documentation pages. An explicit
     * SCRAMBLE_DEV_TOOLS value takes precedence over APP_DEBUG.
     */
    'dev_tools' => [
        'enabled' => env('SCRAMBLE_DEV_TOOLS', env('APP_DEBUG', false)),
    ],

    'renderer' => 'elements',

    'renderers' => [
        /*
         * Stoplight Elements config options: https://docs.stoplight.io/docs/elements/b074dc47b2826-elements-configuration-options
         */
        'elements' => [
            'view' => 'scramble::docs',
            'theme' => 'light',
            'hideTryIt' => false,
            'hideSchemas' => false,
            'logo' => '',
            'tryItCredentialsPolicy' => 'include',
            'layout' => 'responsive',
            'router' => 'hash',
        ],
        /*
         * Scalar API reference config options: https://scalar.com/products/api-references/configuration
         */
        'scalar' => [
            'view' => 'scramble::scalar',
            'cdn' => 'https://cdn.jsdelivr.net/npm/@scalar/api-reference',
            'theme' => 'laravel',
            'proxyUrl' => 'https://proxy.scalar.com',
            'darkMode' => false,
            'showDeveloperTools' => 'never',
            'agent' => ['disabled' => true],
            'credentials' => 'include',
        ],
    ],

    /*
     * The list of servers of the API. By default, when `null`, server URL will be created from
     * `scramble.api_path` and `scramble.api_domain` config variables. When providing an array, you
     * will need to specify the local server URL manually (if needed).
     *
     * Example of non-default config (final URLs are generated using Laravel `url` helper):
     *
     * ```php
     * 'servers' => [
     *     'Live' => 'api',
     *     'Prod' => 'https://scramble.dedoc.co/api',
     * ],
     * ```
     */
    'servers' => null,

    /**
     * Determines how Scramble stores the descriptions of enum cases.
     * Available options:
     * - 'description' – Case descriptions are stored as the enum schema's description using table formatting.
     * - 'extension' – Case descriptions are stored in the `x-enumDescriptions` enum schema extension.
     *
     *    @see https://redocly.com/docs-legacy/api-reference-docs/specification-extensions/x-enum-descriptions
     * - false - Case descriptions are ignored.
     */
    'enum_cases_description_strategy' => 'description',

    /**
     * Determines how Scramble stores the names of enum cases.
     * Available options:
     * - 'names' – Case names are stored in the `x-enumNames` enum schema extension.
     * - 'varnames' - Case names are stored in the `x-enum-varnames` enum schema extension.
     * - false - Case names are not stored.
     */
    'enum_cases_names_strategy' => false,

    /**
     * When Scramble encounters deep objects in query parameters, it flattens the parameters so the generated
     * OpenAPI document correctly describes the API. Flattening deep query parameters is relevant until
     * OpenAPI 3.2 is released and query string structure can be described properly.
     *
     * For example, this nested validation rule describes the object with `bar` property:
     * `['foo.bar' => ['required', 'int']]`.
     *
     * When `flatten_deep_query_parameters` is `true`, Scramble will document the parameter like so:
     * `{"name":"foo[bar]", "schema":{"type":"int"}, "required":true}`.
     *
     * When `flatten_deep_query_parameters` is `false`, Scramble will document the parameter like so:
     *  `{"name":"foo", "schema": {"type":"object", "properties":{"bar":{"type": "int"}}, "required": ["bar"]}, "required":true}`.
     */
    'flatten_deep_query_parameters' => true,

    /*
     * Changed from the published config, which adds `web`: the docs are public (see the `viewApiDocs` gate), so they
     * need no session, and a visit sets no cookie.
     */
    'middleware' => [
        RestrictedDocsAccess::class,
    ],

    'extensions' => [],

    /*
     * Automatically document API security (OpenAPI `security` / `securitySchemes`) based on route
     * middleware.
     *
     * Disabled by default. Uncomment the line below to enable `MiddlewareAuthSecurityStrategy`.
     * When at least one documented route uses middleware matching the configured patterns (by default
     * `auth` and `auth:*`), bearer auth is applied globally. Routes without matching middleware are
     * marked as public (`security: []`).
     *
     * Set to `null` explicitly to disable. If you already configure security manually via
     * `afterOpenApiGenerated` / `extendOpenApi`, keep this disabled to avoid duplicate schemes.
     *
     * Customize with a class-string or [class, options]:
     *
     * 'security_strategy' => [
     *     \Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy::class,
     *     [
     *         'middleware' => ['auth', 'auth:*'],
     *         'scheme' => \Dedoc\Scramble\Support\Generator\SecurityScheme::http('bearer'),
     *     ],
     * ],
     */
    // 'security_strategy' => \Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy::class,
    /*
     * The strategy's default scheme is `SecurityScheme::http('bearer')`, applied to every route behind `auth:sanctum`.
     * Register, login, password reset and the random quote are marked public. The scheme stays out of this file
     * because an object here would break `config:cache`.
     */
    'security_strategy' => MiddlewareAuthSecurityStrategy::class,
];
