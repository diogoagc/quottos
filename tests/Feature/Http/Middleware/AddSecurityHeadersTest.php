<?php

use App\Models\Quote;
use Illuminate\Testing\TestResponse;

it('adds the security headers to a successful JSON response', function () {
    Quote::factory()->published()->create();

    $response = $this->getJson(route('quotes.random'));

    $response->assertOk()->assertSecurityHeaders();
});

it('adds the security headers to an empty response', function () {
    actingAsUser();

    $response = $this->postJson(route('auth.logout-all'));

    $response->assertNoContent()->assertSecurityHeaders();
});

it('adds the security headers to an error, even for a route that does not exist', function (Closure $request, int $status) {
    $response = $request($this);

    $response->assertStatus($status)->assertSecurityHeaders();
})->with([
    'unauthorized' => [fn ($test): TestResponse => $test->getJson(route('quotes.index')), 401],
    'validation error' => [fn ($test): TestResponse => $test->postJson(route('auth.login')), 422],
    'unknown route' => [fn ($test): TestResponse => $test->getJson('api/v1/unknown'), 404],
]);

it('adds the headers to the API docs page, but no CSP that would stop its scripts', function () {
    $response = $this->get(route('scramble.docs.ui'));

    $response->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeaderMissing('Content-Security-Policy');
});

it('asks browsers to keep using HTTPS, only over HTTPS', function () {
    $this->get('https://localhost/up')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    $this->get('http://localhost/up')->assertHeaderMissing('Strict-Transport-Security');
});
