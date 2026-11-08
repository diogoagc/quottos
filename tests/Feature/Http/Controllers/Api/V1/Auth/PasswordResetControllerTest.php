<?php

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

describe('store', function () {
    it('sets the new password and revokes every access token', function () {
        Event::fake([PasswordReset::class]);
        $user = User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret']);
        $user->createToken('auth_token');
        $user->createToken('other_device');

        $response = $this->postJson(route('auth.password.reset'), [
            'token' => Password::createToken($user),
            'email' => 'jane@example.com',
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
        ]);

        $response->assertNoContent();
        expect(Hash::check('new-secret', $user->fresh()->password))->toBeTrue();
        expect($user->tokens()->exists())->toBeFalse();
        Event::assertDispatched(PasswordReset::class, fn (PasswordReset $event): bool => $event->user->is($user));
    });

    it('accepts the email in any case', function () {
        $user = User::factory()->create(['email' => 'jane@example.com']);

        $response = $this->postJson(route('auth.password.reset'), [
            'token' => Password::createToken($user),
            'email' => 'JANE@Example.com',
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
        ]);

        $response->assertNoContent();
    });

    it('returns 422 when the token was already used', function () {
        $user = User::factory()->create(['email' => 'jane@example.com']);
        $payload = [
            'token' => Password::createToken($user),
            'email' => 'jane@example.com',
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
        ];
        $this->postJson(route('auth.password.reset'), $payload);

        $response = $this->postJson(route('auth.password.reset'), $payload);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['token' => 'This password reset token is invalid.']);
    });

    it('returns 422 with the same message and keeps the password when the reset cannot be verified', function (string $email, ?string $token, int $minutesLater) {
        $user = User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret']);
        $validToken = Password::createToken($user);
        $this->travel($minutesLater)->minutes();

        $response = $this->postJson(route('auth.password.reset'), [
            'token' => $token ?? $validToken,
            'email' => $email,
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
        ]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['token' => 'This password reset token is invalid.']);
        expect(Hash::check('secret', $user->fresh()->password))->toBeTrue();
    })->with([
        'wrong token' => ['jane@example.com', 'wrong-token', 0],
        'unknown email' => ['john@example.com', null, 0],
        'token older than 60 minutes' => ['jane@example.com', null, 61],
    ]);

    it('returns 422 when the token, email and password are missing', function () {
        $response = $this->postJson(route('auth.password.reset'), []);

        $response->assertUnprocessable()->assertJsonApiValidationErrors([
            'token' => 'The token field is required.',
            'email' => 'The email field is required.',
            'password' => 'The password field is required.',
        ]);
    });

    it('returns 422 when the password confirmation does not match', function () {
        $user = User::factory()->create(['email' => 'jane@example.com']);

        $response = $this->postJson(route('auth.password.reset'), [
            'token' => Password::createToken($user),
            'email' => 'jane@example.com',
            'password' => 'new-secret',
            'password_confirmation' => 'other-secret',
        ]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['password' => 'The password field confirmation does not match.']);
    });

    it('returns 429 after 5 attempts in a minute', function () {
        $wrongAttempt = [
            'token' => 'wrong-token',
            'email' => 'jane@example.com',
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
        ];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson(route('auth.password.reset'), $wrongAttempt);
        }

        $response = $this->postJson(route('auth.password.reset'), $wrongAttempt);

        $response->assertTooManyRequests();
    });
});
