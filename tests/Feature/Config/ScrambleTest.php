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

it('documents only v1, with /v1 as the server and paths starting at the resource', function () {
    $response = $this->getJson(route('scramble.docs.document'));

    $response->assertOk()
        ->assertJsonPath('servers', [['url' => url('v1')]])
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
        ->filter(fn (RoutingRoute $route): bool => Str::startsWith($route->uri(), 'v1/'))
        ->flatMap(fn (RoutingRoute $route): array => collect($route->methods())
            ->reject(fn (string $method): bool => $method === 'HEAD' || ($method === 'PATCH' && in_array('PUT', $route->methods(), true)))
            ->map(fn (string $method): string => 'paths.'.Str::after($route->uri(), 'v1').'.'.Str::lower($method))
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

it('leaves out a response Scramble infers but the endpoint never answers', function (string $path, string $method, string $status) {
    $response = $this->getJson(route('scramble.docs.document'));

    expect($response->json("paths.{$path}.{$method}.responses"))->toBeArray()->not->toHaveKey($status);
})->with([
    'a 409 for the profile update, which never changes the admin flag' => ['/auth/user', 'patch', '409'],
    'a 422 for verifying the email, whose request has no rules' => ['/auth/email/verify/{id}/{hash}', 'post', '422'],
    'a 403 for the random quote, which anyone may see' => ['/quotes/random', 'get', '403'],
]);

it('documents the page parameter of every list', function () {
    $response = $this->getJson(route('scramble.docs.document'));

    foreach (['/authors', '/categories', '/quotes', '/users'] as $path) {
        expect(collect($response->json("paths.{$path}.get.parameters"))->pluck('name'))->toContain('page');
    }
});

it('generates an OpenAPI 3.1 document whose references all resolve and whose operations are complete', function () {
    $document = $this->getJson(route('scramble.docs.document'))->assertOk()->json();

    $references = [];
    array_walk_recursive($document, function (mixed $value, int|string $key) use (&$references): void {
        if ($key === '$ref') {
            $references[] = $value;
        }
    });

    $resolves = function (string $reference) use ($document): bool {
        $target = $document;

        foreach (explode('/', Str::after($reference, '#/')) as $segment) {
            $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);

            if (! is_array($target) || ! array_key_exists($segment, $target)) {
                return false;
            }

            $target = $target[$segment];
        }

        return true;
    };

    $operations = collect($document['paths'])
        ->flatMap(fn (array $path): array => array_values(Arr::only($path, ['get', 'post', 'put', 'patch', 'delete'])));

    expect($document['openapi'])->toStartWith('3.1.')
        ->and($document['info'])->toHaveKeys(['title', 'version'])
        ->and($references)->not->toBeEmpty()
        ->and(collect($references)->reject($resolves)->values()->all())->toBe([])
        ->and($operations->reject(fn (array $operation): bool => filled($operation['summary'] ?? null) && filled($operation['responses'] ?? null))->all())->toBe([])
        ->and($operations->pluck('operationId')->duplicates()->all())->toBe([]);
});

it('serves the docs page without starting a session or setting a cookie', function () {
    $response = $this->get(route('scramble.docs.ui'));

    $response->assertOk();
    expect($response->headers->getCookies())->toBeEmpty();
});
