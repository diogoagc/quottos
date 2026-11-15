<?php

use App\Models\User;

it('does not authenticate an API request from a session, only from a bearer token', function () {
    $this->actingAs(User::factory()->create(), 'web');

    $response = $this->getJson(route('auth.me'));

    $response->assertUnauthorized();
});

it('does not register the CSRF cookie route of the cookie-based authentication', function () {
    $response = $this->get('/sanctum/csrf-cookie');

    $response->assertNotFound();
});
