<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\LogApiRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    /**
     * The app is served on its own subdomain (`api.quottos.com`), so `routes/api.php` gets no `/api` prefix: its
     * routes start at `/v1`.
     */
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: '',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->throttleApi();

        /**
         * Only trust the host of `APP_URL` and its subdomains, outside `local` and the tests. The app builds its URLs
         * from `APP_URL`, but what reads the request's own URL, such as the pagination links and the signature check,
         * answers a 400 instead of using a forged `Host` header.
         *
         * The health check answers whatever the host: Laravel Cloud probes each instance at its IP address, and `/up`
         * reads nothing from the request's URL.
         */
        $middleware->trustHosts(at: fn (): array => request()->is('up') ? ['.*'] : []);

        /**
         * Global, so every response gets the security headers: unknown routes and errors included.
         */
        $middleware->append(AddSecurityHeaders::class);

        /**
         * Global, so every `/v1` request is logged: unknown routes, 401s and 429s included.
         */
        $middleware->append(LogApiRequests::class);

        /**
         * The app has no login page, so `auth:sanctum` answers guests with a 401 instead of redirecting them to a
         * `login` route that doesn't exist.
         */
        $middleware->redirectGuestsTo(null);

        /**
         * `verified` answers a 403 instead of redirecting to a verification page the app doesn't have.
         */
        $middleware->alias(['verified' => EnsureEmailIsVerified::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        /**
         * The API answers in JSON whatever the `Accept` header says, so it never returns an HTML page or a redirect.
         */
        $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => $request->is('v1', 'v1/*') || $request->expectsJson());

        /**
         * Turn the API's JSON errors into JSON:API error objects: `{"errors": [{status, title, detail, source, meta}]}`.
         *
         * - A 422 has one error per message. Body fields are named by a JSON pointer (`/categories/0`), and query
         *   parameters of GET requests by their name (`filter[category]`).
         * - Every 404 says "Resource not found.", so the message never names a model class or tells a private record
         *   apart from a missing one.
         * - With `APP_DEBUG` on, the exception, file, line and trace go in `meta`.
         *
         * Laravel renders the response first, so its status code and headers (`Retry-After`, `Allow`, …) are kept.
         */
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            if (! $request->is('v1', 'v1/*') || ! $response instanceof JsonResponse || $response->getStatusCode() < 400) {
                return $response;
            }

            $status = $response->getStatusCode();
            $body = (array) $response->getData(true);

            $error = [
                'status' => (string) $status,
                'title' => Response::$statusTexts[$status] ?? 'Error',
            ];

            $source = fn (string $field): array => $request->isMethodSafe()
                ? ['parameter' => Str::of($field)->explode('.')->reduce(
                    fn (?string $name, string $segment): string => $name === null ? $segment : "{$name}[{$segment}]",
                )]
                : ['pointer' => '/'.str_replace('.', '/', $field)];

            $errors = $status === 422 && ! empty($body['errors'])
                ? collect($body['errors'])
                    ->flatMap(fn (array $messages, string $field): array => array_map(
                        fn (string $message): array => [...$error, 'detail' => $message, 'source' => $source($field)],
                        $messages,
                    ))
                    ->values()
                    ->all()
                : [array_filter([
                    ...$error,
                    'detail' => $status === 404 ? 'Resource not found.' : ($body['message'] ?? $error['title']),
                    'meta' => Arr::except($body, ['message', 'errors']),
                ])];

            return $response
                ->setData(['errors' => $errors])
                ->header('Content-Type', 'application/vnd.api+json');
        });
    })->create();
