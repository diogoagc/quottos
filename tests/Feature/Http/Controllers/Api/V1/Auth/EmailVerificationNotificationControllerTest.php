<?php

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

describe('store', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->postJson(route('auth.verification.send'));

        $response->assertUnauthorized();
    });

    it('emails a new verification link to a user who is not verified yet', function () {
        Notification::fake();
        $user = actingAsUnverifiedUser();

        $response = $this->postJson(route('auth.verification.send'));

        $response->assertNoContent();
        Notification::assertSentTo($user, VerifyEmail::class);
    });

    it('sends nothing when the address is already verified', function () {
        Notification::fake();
        actingAsUser();

        $response = $this->postJson(route('auth.verification.send'));

        $response->assertNoContent();
        Notification::assertNothingSent();
    });

    it('returns 429 after 6 requests in a minute', function () {
        Notification::fake();
        actingAsUnverifiedUser();

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->postJson(route('auth.verification.send'));
        }

        $response = $this->postJson(route('auth.verification.send'));

        $response->assertTooManyRequests();
        Notification::assertCount(6);
    });

    it('returns 429 after 10 requests in an hour', function () {
        Notification::fake();
        actingAsUnverifiedUser();

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->postJson(route('auth.verification.send'));
            $this->travel(11)->seconds();
        }

        $response = $this->postJson(route('auth.verification.send'));

        $response->assertTooManyRequests();
        Notification::assertCount(10);
    });
});
