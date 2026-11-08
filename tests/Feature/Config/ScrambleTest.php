<?php

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/*
 * Generate the document on every request. A copy cached by `scramble:cache` in the file store would hide the config.
 */
beforeEach(function () {
    config(['scramble.cache.store' => 'array']);
});

it('documents only v1, with /api/v1 as the server and paths starting at the resource', function () {
    $response = $this->getJson(route('scramble.docs.document'));

    $response->assertOk()
        ->assertJsonPath('servers', [['url' => url('api/v1')]])
        ->assertJsonPath('paths./quotes/random.get.summary', 'Show a random quote');
});

it('requires a Bearer token on routes behind auth:sanctum', function () {
    $response = $this->getJson(route('scramble.docs.document'));

    $response->assertJsonPath('components.securitySchemes.*', [['type' => 'http', 'scheme' => 'bearer']])
        ->assertJsonPath('security', [['http' => []]])
        ->assertJsonMissingPath('paths./quotes.get.security');
});

it('marks the routes that need no token as public', function () {
    $response = $this->getJson(route('scramble.docs.document'));

    $response->assertJsonPath('paths./auth/register.post.security', [])
        ->assertJsonPath('paths./auth/login.post.security', [])
        ->assertJsonPath('paths./auth/forgot-password.post.security', [])
        ->assertJsonPath('paths./auth/reset-password.post.security', [])
        ->assertJsonPath('paths./quotes/random.get.security', []);
});

it('documents every API route', function () {
    $document = $this->getJson(route('scramble.docs.document'))->json();

    $undocumentedOperations = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => Str::startsWith($route->uri(), 'api/v1/'))
        ->flatMap(fn (RoutingRoute $route): array => collect($route->methods())
            ->reject(fn (string $method): bool => $method === 'HEAD' || ($method === 'PATCH' && in_array('PUT', $route->methods(), true)))
            ->map(fn (string $method): string => 'paths.'.Str::after($route->uri(), 'api/v1').'.'.Str::lower($method))
            ->all())
        ->reject(fn (string $operation): bool => Arr::has($document, $operation))
        ->values();

    expect($undocumentedOperations)->toBeEmpty();
});

it('documents the endpoints that create a resource as 201 Created', function () {
    $response = $this->getJson(route('scramble.docs.document'));

    foreach (['/authors', '/categories', '/quotes', '/auth/register'] as $path) {
        expect($response->json("paths.{$path}.post.responses"))->toHaveKey('201')->not->toHaveKey('200');
    }
});

it('documents the page parameter of every list', function () {
    $response = $this->getJson(route('scramble.docs.document'));

    foreach (['/authors', '/categories', '/quotes', '/users'] as $path) {
        expect(collect($response->json("paths.{$path}.get.parameters"))->pluck('name'))->toContain('page');
    }
});
