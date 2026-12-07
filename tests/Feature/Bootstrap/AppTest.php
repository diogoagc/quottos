<?php

use App\Models\Author;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

describe('errors', function () {
    beforeEach(function () {
        config(['app.debug' => false]);
    });

    it('returns a JSON:API 401 to a guest who sends no Accept header', function () {
        $response = $this->get(route('authors.index'));

        $response->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/vnd.api+json')
            ->assertExactJson(['errors' => [
                ['status' => '401', 'title' => 'Unauthorized', 'detail' => 'Unauthenticated.'],
            ]]);
    });

    it('returns a JSON:API 422 instead of a redirect when a request without an Accept header fails validation', function () {
        $response = $this->post(route('auth.register'), [
            'name' => 'Jane Doe',
            'password' => 'secret',
            'password_confirmation' => 'secret',
        ]);

        $response->assertUnprocessable()->assertExactJson(['errors' => [[
            'status' => '422',
            'title' => 'Unprocessable Content',
            'detail' => 'The email field is required.',
            'source' => ['pointer' => '/email'],
        ]]]);
    });

    it('points to a nested body field that fails validation', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();

        $response = $this->postJson(route('quotes.store'), [
            'content' => 'Imagination is more important than knowledge.',
            'author_id' => $author->id,
            'categories' => [(string) Str::uuid7()],
        ]);

        $response->assertUnprocessable()->assertExactJson(['errors' => [[
            'status' => '422',
            'title' => 'Unprocessable Content',
            'detail' => 'The selected categories.0 is invalid.',
            'source' => ['pointer' => '/categories/0'],
        ]]]);
    });

    it('names the query parameter that fails validation on a GET request', function () {
        actingAsUser();

        $response = $this->getJson(route('authors.index', ['filter' => ['mine' => 'maybe']]));

        $response->assertUnprocessable()->assertExactJson(['errors' => [[
            'status' => '422',
            'title' => 'Unprocessable Content',
            'detail' => 'The selected filter.mine is invalid.',
            'source' => ['parameter' => 'filter[mine]'],
        ]]]);
    });

    it('returns 404 with the same detail and no model class when :dataset', function (string $url) {
        actingAsUser();

        $response = $this->getJson($url);

        $response->assertNotFound()->assertExactJson(['errors' => [
            ['status' => '404', 'title' => 'Not Found', 'detail' => 'Resource not found.'],
        ]]);
    })->with([
        'the author does not exist' => fn (): string => route('authors.show', (string) Str::uuid7()),
        'the author belongs to another user' => fn (): string => route('authors.show', Author::factory()->create()),
        'the route does not exist' => fn (): string => url('v1/unknown'),
    ]);

    it('keeps the Retry-After header on a JSON:API 429', function () {
        $this->freezeTime();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson(route('auth.login'), ['email' => 'jane@example.com', 'password' => 'wrong']);
        }

        $response = $this->withHeader('Origin', 'https://app.test')
            ->postJson(route('auth.login'), ['email' => 'jane@example.com', 'password' => 'wrong']);

        $response->assertTooManyRequests()
            ->assertHeader('Access-Control-Expose-Headers', 'Retry-After')
            ->assertHeader('Retry-After', 60)
            ->assertExactJson(['errors' => [
                ['status' => '429', 'title' => 'Too Many Requests', 'detail' => 'Too Many Attempts.'],
            ]]);
    });

    it('returns a JSON:API 500 without the exception details, and still reports the exception', function () {
        Exceptions::fake();
        Route::get('v1/failing', fn () => throw new RuntimeException('The database password is hunter2.'));

        $response = $this->getJson('v1/failing');

        $response->assertInternalServerError()->assertExactJson(['errors' => [
            ['status' => '500', 'title' => 'Internal Server Error', 'detail' => 'Server Error'],
        ]]);
        Exceptions::assertReported(RuntimeException::class);
    });

    it('adds the exception, file, line and trace to the meta of an error when debug is on', function () {
        config(['app.debug' => true]);
        Route::get('v1/failing', fn () => throw new RuntimeException('Something broke.'));

        $response = $this->getJson('v1/failing');

        $response->assertInternalServerError()
            ->assertJsonPath('errors.0.detail', 'Something broke.')
            ->assertJsonPath('errors.0.meta.exception', RuntimeException::class)
            ->assertJsonStructure(['errors' => [['meta' => ['exception', 'file', 'line', 'trace']]]]);
    });
});

describe('rate limiting', function () {
    it('applies the api rate limiter to every API route', function () {
        $routesWithoutLimiter = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route): bool => Str::startsWith($route->uri(), 'v1/'))
            ->reject(fn (RoutingRoute $route): bool => in_array(
                ThrottleRequests::class.':api',
                Route::gatherRouteMiddleware($route),
                true,
            ))
            ->map(fn (RoutingRoute $route): string => $route->uri());

        expect($routesWithoutLimiter)->toBeEmpty();
    });

    it('applies the writes rate limiter to every route that needs a token', function () {
        $routesWithoutLimiter = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route): bool => Str::startsWith($route->uri(), 'v1/'))
            ->filter(fn (RoutingRoute $route): bool => in_array('auth:sanctum', $route->gatherMiddleware(), true))
            ->reject(fn (RoutingRoute $route): bool => in_array(
                ThrottleRequests::class.':writes',
                Route::gatherRouteMiddleware($route),
                true,
            ))
            ->map(fn (RoutingRoute $route): string => $route->uri());

        expect($routesWithoutLimiter)->toBeEmpty();
    });

    it('gives the endpoints that need no token but check credentials or send emails a strict limiter', function (string $routeName, string $limiter) {
        $route = Route::getRoutes()->getByName($routeName);

        expect(Route::gatherRouteMiddleware($route))->toContain(ThrottleRequests::class.':'.$limiter);
    })->with([
        ['auth.register', 'register'],
        ['auth.login', 'login'],
        ['auth.password.forgot', 'password-reset'],
        ['auth.password.reset', 'password-reset'],
    ]);
});

describe('trusted hosts', function () {
    /*
     * Laravel only checks the host outside `local` and the tests, and the trusted hosts stay set on the Request class.
     */
    beforeEach(function () {
        $this->app->detectEnvironment(fn (): string => 'production');
    });

    afterEach(function () {
        Request::setTrustedHosts([]);
    });

    it('answers the health check at the IP address Laravel Cloud probes an instance at', function () {
        $response = $this->get('http://[2a05:d014:145b:561b:4782::c9]/up');

        $response->assertOk();
    });

    it('returns 400 to an API request whose host is not the host of APP_URL', function () {
        $response = $this->getJson('http://[2a05:d014:145b:561b:4782::c9]/v1/quotes/random');

        $response->assertBadRequest();
    });
});
