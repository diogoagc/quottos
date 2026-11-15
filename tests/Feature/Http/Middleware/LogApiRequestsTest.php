<?php

use App\Models\ApiRequestLog;
use App\Models\Author;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;

it('logs a guest request without a user', function () {
    $this->freezeSecond();
    Quote::factory()->published()->create();

    $this->getJson(route('quotes.random'))->assertOk();

    $log = ApiRequestLog::query()->sole();
    expect($log)
        ->user_id->toBeNull()
        ->method->toBe('GET')
        ->route_name->toBe('quotes.random')
        ->route_pattern->toBe('/v1/quotes/random')
        ->status_code->toBe(200)
        ->duration_ms->toBeGreaterThanOrEqual(0)
        ->created_at->toEqual(now())
        ->and($log->wasSuccessful())->toBeTrue();
});

it('logs an authenticated request with its user', function () {
    $user = actingAsUser();

    $this->getJson(route('authors.index'))->assertOk();

    expect(ApiRequestLog::query()->sole()->user_id)->toBe($user->id);
});

it('logs the user of a token sent to a public endpoint', function () {
    $user = User::factory()->create();
    Quote::factory()->published()->create();

    $this->withToken($user->createToken('auth_token')->plainTextToken)->getJson(route('quotes.random'))->assertOk();

    expect(ApiRequestLog::query()->sole()->user_id)->toBe($user->id);
});

it('logs a failed request with its status', function (Closure $request, int $status, ?string $routeName) {
    $request($this);

    $log = ApiRequestLog::query()->sole();
    expect($log)
        ->status_code->toBe($status)
        ->route_name->toBe($routeName)
        ->and($log->wasSuccessful())->toBeFalse();
})->with([
    'unauthorized' => [fn ($test) => $test->getJson(route('quotes.index')), 401, 'quotes.index'],
    'validation error' => [fn ($test) => $test->postJson(route('auth.login')), 422, 'auth.login'],
    'unknown route' => [fn ($test) => $test->getJson('v1/unknown/route'), 404, null],
]);

it('stores the route pattern, never the URL with its ids or query string', function () {
    $user = actingAsUser();
    $author = Author::factory()->for($user, 'creator')->create();

    $this->getJson(route('authors.show', [$author, 'include' => 'quotes']))->assertOk();

    $log = ApiRequestLog::query()->sole();
    expect($log->route_pattern)->toBe('/v1/authors/{author}')
        ->and(json_encode($log->getAttributes()))->not->toContain($author->id)
        ->not->toContain('include');
});

it('stores no body, header, token or IP', function () {
    $user = User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret']);

    $this->postJson(route('auth.login'), ['email' => 'jane@example.com', 'password' => 'secret'])->assertOk();

    $log = ApiRequestLog::query()->sole();
    expect(array_keys($log->getAttributes()))->toEqualCanonicalizing([
        'id', 'user_id', 'method', 'route_name', 'route_pattern', 'status_code', 'duration_ms', 'created_at',
    ])->and(json_encode($log->getAttributes()))->not->toContain('secret')->not->toContain('jane@example.com');
});

it('logs a request refused by the rate limiter', function () {
    for ($attempt = 1; $attempt <= 6; $attempt++) {
        $this->postJson(route('auth.login'), ['email' => 'jane@example.com', 'password' => 'wrong']);
    }

    expect(ApiRequestLog::query()->latest()->first()->status_code)->toBe(429);
});

it('does not log requests outside the API', function () {
    $this->get('/up')->assertOk();

    $this->assertDatabaseEmpty('api_request_logs');
});

it('does not log requests in maintenance mode', function () {
    $this->artisan('down');

    try {
        $this->getJson(route('quotes.random'))->assertServiceUnavailable();
    } finally {
        $this->artisan('up');
    }

    $this->assertDatabaseEmpty('api_request_logs');
});

it('reports a log that cannot be written without breaking the response', function () {
    Exceptions::fake();
    Quote::factory()->published()->create();
    Schema::drop('api_request_logs');

    $response = $this->getJson(route('quotes.random'));

    $response->assertOk();
    Exceptions::assertReported(QueryException::class);
});
