<?php

use App\Http\Middleware\EnsureEmailIsVerified;
use App\Models\Author;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

it('refuses a user whose email is not verified with a JSON:API 403', function (string $method, Closure $url, array $body) {
    config(['app.debug' => false]);
    actingAsUnverifiedUser();

    $response = $this->json($method, $url(), $body);

    $response->assertForbidden()->assertExactJson(['errors' => [
        ['status' => '403', 'title' => 'Forbidden', 'detail' => 'Your email address is not verified.'],
    ]]);
})->with([
    'list quotes' => ['GET', fn (): string => route('quotes.index'), []],
    'create a quote' => ['POST', fn (): string => route('quotes.store'), ['content' => 'To be.']],
    'list authors' => ['GET', fn (): string => route('authors.index'), []],
    'create an author' => ['POST', fn (): string => route('authors.store'), ['name' => 'Ada Lovelace']],
    'create a category' => ['POST', fn (): string => route('categories.store'), ['name' => 'Wisdom']],
    'show an author' => ['GET', fn (): string => route('authors.show', Author::factory()->create()), []],
    'list users' => ['GET', fn (): string => route('users.index'), []],
    'change the password' => ['PUT', fn (): string => route('auth.password.update'), []],
    'delete the account' => ['DELETE', fn (): string => route('auth.me.destroy'), []],
]);

it('refuses an unverified admin too', function () {
    $admin = actingAsAdmin();
    $admin->forceFill(['email_verified_at' => null])->save();

    $response = $this->getJson(route('users.index'));

    $response->assertForbidden()->assertJsonPath('errors.0.detail', 'Your email address is not verified.');
});

it('answers JSON instead of redirecting, whatever the Accept header', function () {
    actingAsUnverifiedUser();

    $response = $this->get(route('quotes.index'));

    $response->assertForbidden()->assertHeader('Content-Type', 'application/vnd.api+json');
});

it('lets a user whose email is not verified reach what verifying it needs', function (string $method, string $routeName, int $status) {
    actingAsUnverifiedUser();

    $response = $this->json($method, route($routeName), $method === 'PATCH' ? ['name' => 'Ada Lovelace'] : []);

    $response->assertStatus($status);
})->with([
    'show the account' => ['GET', 'auth.me', 200],
    'change the name or email' => ['PATCH', 'auth.me.update', 200],
    'ask for a verification link' => ['POST', 'auth.verification.send', 204],
    'log out' => ['POST', 'auth.logout', 204],
    'log out everywhere' => ['POST', 'auth.logout-all', 204],
]);

it('protects every route that needs a token, except the ones that verifying the email needs', function () {
    $reachableUnverified = [
        'auth.logout',
        'auth.logout-all',
        'auth.me',
        'auth.me.update',
        'auth.verification.verify',
        'auth.verification.send',
    ];

    $routesWithoutCheck = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => Str::startsWith($route->uri(), 'api/'))
        ->filter(fn (RoutingRoute $route): bool => in_array('auth:sanctum', $route->gatherMiddleware(), true))
        ->reject(fn (RoutingRoute $route): bool => in_array($route->getName(), $reachableUnverified, true))
        ->reject(fn (RoutingRoute $route): bool => in_array(EnsureEmailIsVerified::class, Route::gatherRouteMiddleware($route), true))
        ->map(fn (RoutingRoute $route): string => $route->getName())
        ->values();

    expect($routesWithoutCheck)->toBeEmpty();
});
