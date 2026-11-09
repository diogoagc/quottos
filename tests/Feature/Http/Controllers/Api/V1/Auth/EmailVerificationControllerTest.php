<?php

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;

describe('store', function () {
    it('returns 401 when no token is provided', function () {
        $user = User::factory()->unverified()->create();

        $response = $this->postJson(verificationUrl($user));

        $response->assertUnauthorized();
        expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
    });

    it('verifies the email address of the user the link was sent to', function () {
        Event::fake([Verified::class]);
        $this->freezeSecond();
        $user = actingAsUnverifiedUser();

        $response = $this->postJson(verificationUrl($user));

        $response->assertNoContent();
        expect($user->fresh()->email_verified_at)->toEqual(now());
        Event::assertDispatched(Verified::class, fn (Verified $event): bool => $event->user->is($user));
    });

    it('lets the user use the API once verified', function () {
        $user = actingAsUnverifiedUser();
        $this->getJson(route('quotes.index'))->assertForbidden();

        $this->postJson(verificationUrl($user))->assertNoContent();

        $this->getJson(route('quotes.index'))->assertOk();
    });

    it('keeps the first verification date of an address that is already verified', function () {
        Event::fake([Verified::class]);
        $user = Sanctum::actingAs(User::factory()->create(['email_verified_at' => '2026-01-01 10:00:00']));

        $response = $this->postJson(verificationUrl($user));

        $response->assertNoContent();
        expect($user->fresh()->email_verified_at)->toEqual(now()->parse('2026-01-01 10:00:00'));
        Event::assertNotDispatched(Verified::class);
    });

    it('returns 403 when the link was altered', function () {
        $user = actingAsUnverifiedUser();

        $response = $this->postJson(verificationUrl($user).'0');

        $response->assertForbidden()->assertJsonPath('errors.0.detail', 'Invalid signature.');
        expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
    });

    it('returns 403 when the link has expired', function () {
        $user = actingAsUnverifiedUser();
        $url = verificationUrl($user);
        $this->travel(61)->minutes();

        $response = $this->postJson($url);

        $response->assertForbidden()->assertJsonPath('errors.0.detail', 'Invalid signature.');
        expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
    });

    it('returns 403 when the link was sent to another account', function () {
        $otherUser = User::factory()->unverified()->create();
        $user = actingAsUnverifiedUser();

        $response = $this->postJson(verificationUrl($otherUser));

        $response->assertForbidden();
        expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
        expect($otherUser->fresh()->hasVerifiedEmail())->toBeFalse();
    });

    it('returns 403 when the link was sent to a previous email address', function () {
        $user = actingAsUnverifiedUser();
        $url = verificationUrl($user);
        $user->update(['email' => 'new@example.com']);

        $response = $this->postJson($url);

        $response->assertForbidden();
        expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
    });

    it('returns 429 after 6 attempts in a minute', function () {
        $user = actingAsUnverifiedUser();

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->postJson(verificationUrl($user).'0');
        }

        $response = $this->postJson(verificationUrl($user));

        $response->assertTooManyRequests();
    });
});
