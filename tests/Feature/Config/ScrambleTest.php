<?php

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
