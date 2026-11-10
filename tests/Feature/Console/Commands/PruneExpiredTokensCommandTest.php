<?php

use App\Models\User;
use Illuminate\Support\Facades\Password;

it('deletes the access tokens whose expiry has passed, and keeps the ones that never expire, however old', function () {
    $user = User::factory()->create();
    $this->travelTo('2020-01-01 00:00:00');
    $tokenThatNeverExpires = $user->createToken('phone')->accessToken;
    $this->travelTo('2026-06-01 12:00:00');
    $expiredToken = $user->createToken('expired', expiresAt: now()->subSecond())->accessToken;
    $tokenThatExpiresLater = $user->createToken('later', expiresAt: now()->addDay())->accessToken;

    $this->artisan('app:prune-expired-tokens')
        ->expectsOutputToContain('Deleted 1 expired access token and the expired password reset tokens.')
        ->assertSuccessful();

    $this->assertModelMissing($expiredToken);
    $this->assertModelExists($tokenThatNeverExpires);
    $this->assertModelExists($tokenThatExpiresLater);
});

it('deletes the access tokens older than sanctum.expiration when it is set', function () {
    config(['sanctum.expiration' => 60]);
    $user = User::factory()->create();
    $this->travelTo('2026-06-01 11:00:00');
    $expiredToken = $user->createToken('expired')->accessToken;
    $this->travelTo('2026-06-01 11:00:01');
    $validToken = $user->createToken('valid')->accessToken;
    $this->travelTo('2026-06-01 12:00:00');

    $this->artisan('app:prune-expired-tokens')->assertSuccessful();

    $this->assertModelMissing($expiredToken);
    $this->assertModelExists($validToken);
});

it('deletes the password reset tokens that have expired, and keeps the fresh ones', function () {
    $userWithExpiredToken = User::factory()->create(['email' => 'jane@example.com']);
    $userWithFreshToken = User::factory()->create(['email' => 'john@example.com']);
    $this->travelTo('2026-06-01 11:00:00');
    Password::broker()->createToken($userWithExpiredToken);
    $this->travelTo('2026-06-01 12:00:01');
    Password::broker()->createToken($userWithFreshToken);

    $this->artisan('app:prune-expired-tokens')->assertSuccessful();

    $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'jane@example.com']);
    $this->assertDatabaseHas('password_reset_tokens', ['email' => 'john@example.com']);
});
