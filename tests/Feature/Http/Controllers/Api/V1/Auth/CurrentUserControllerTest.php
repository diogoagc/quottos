<?php

it('returns 401 when no token is provided', function () {
    $response = $this->getJson(route('auth.me'));

    $response->assertUnauthorized();
});

it('returns the authenticated user without the password', function () {
    $user = actingAsUser();

    $response = $this->getJson(route('auth.me'));

    $response->assertOk()
        ->assertJsonPath('data.id', (string) $user->id)
        ->assertJsonPath('data.attributes.email', $user->email)
        ->assertJsonMissingPath('data.attributes.password');
});
