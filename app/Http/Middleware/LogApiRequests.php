<?php

namespace App\Http\Middleware;

use App\Actions\Logs\RecordApiUsage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Log every request to `/v1` for usage statistics (see `ApiRequestLog`).
 *
 * It is global, so it also logs what never reaches a controller: unknown routes, 401s and 429s. The duration is
 * measured around the rest of the stack, and the row is written in `terminate()`, once the response has been sent, so
 * logging adds nothing to the response time. A failing write is reported and never breaks the request. Nothing is
 * logged in maintenance mode (`php artisan down`), so the database gets no writes while it is restored or migrated.
 *
 * The middleware only gathers what to log: the `RecordApiUsage` action writes the row.
 */
final class LogApiRequests
{
    public function __construct(
        private readonly RecordApiUsage $recordApiUsage,
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = hrtime(true);

        $response = $next($request);

        $request->attributes->set('api_request_duration_ms', (int) round((hrtime(true) - $startedAt) / 1_000_000));

        return $response;
    }

    /**
     * Write the log row after the response has been sent.
     *
     * The user is resolved through the Sanctum guard, so a token sent to a public endpoint, like the random quote,
     * counts too. Only the route's pattern is kept, never the URL with its ids, query string or signature.
     */
    public function terminate(Request $request, Response $response): void
    {
        if (! $request->is('v1', 'v1/*') || app()->isDownForMaintenance()) {
            return;
        }

        try {
            $this->recordApiUsage->handle([
                'user_id' => $request->user('sanctum')?->getAuthIdentifier(),
                'method' => $request->getMethod(),
                'route_name' => $request->route()?->getName(),
                'route_pattern' => $request->route() ? '/'.$request->route()->uri() : null,
                'status_code' => $response->getStatusCode(),
                'duration_ms' => $request->attributes->getInt('api_request_duration_ms'),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
