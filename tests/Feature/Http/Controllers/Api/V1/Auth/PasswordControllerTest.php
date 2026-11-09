<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

describe('update', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->putJson(route('auth.password.update'), [
            'current_password' => 'secret',
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
        ]);

        $response->assertUnauthorized();
    });

    it('changes the password and revokes every token, the one used for the request included', function () {
        $user = User::factory()->create(['password' => 'secret']);
        $token = $user->createToken('auth_token')->plainTextToken;
        $user->createToken('other_device');

        $response = $this->withToken($token)->putJson(route('auth.password.update'), [
            'current_password' => 'secret',
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
        ]);

        $response->assertNoContent();
        expect(Hash::check('new-secret', $user->fresh()->password))->toBeTrue();
        expect($user->tokens()->exists())->toBeFalse();
    });

    it('makes the caller log in again with the new password', function () {
        $user = User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret']);
        $token = $user->createToken('auth_token')->plainTextToken;
        $this->withToken($token)->putJson(route('auth.password.update'), [
            'current_password' => 'secret',
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
        ])->assertNoContent();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson(route('auth.me'))->assertUnauthorized();
        $this->postJson(route('auth.login'), ['email' => 'jane@example.com', 'password' => 'secret'])->assertUnprocessable();
        $this->postJson(route('auth.login'), ['email' => 'jane@example.com', 'password' => 'new-secret'])->assertOk();
    });

    it('keeps the tokens of other users', function () {
        $user = User::factory()->create(['password' => 'secret']);
        $token = $user->createToken('auth_token')->plainTextToken;
        $otherUser = User::factory()->create();
        $otherUser->createToken('auth_token');

        $response = $this->withToken($token)->putJson(route('auth.password.update'), [
            'current_password' => 'secret',
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
        ]);

        $response->assertNoContent();
        expect($otherUser->tokens()->count())->toBe(1);
    });

    it('returns 422 when the current password is wrong', function () {
        $user = Sanctum::actingAs(User::factory()->create(['password' => 'secret']));

        $response = $this->putJson(route('auth.password.update'), [
            'current_password' => 'wrong',
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
        ]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['current_password' => 'The password is incorrect.']);
        expect(Hash::check('secret', $user->fresh()->password))->toBeTrue();
    });

    it('returns 422 when the current password is not a string', function () {
        Sanctum::actingAs(User::factory()->create(['password' => 'secret']));

        $response = $this->putJson(route('auth.password.update'), [
            'current_password' => ['secret'],
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
        ]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['current_password' => 'The current password field must be a string.']);
    });

    it('returns 422 when the passwords are missing', function () {
        actingAsUser();

        $response = $this->putJson(route('auth.password.update'), []);

        $response->assertUnprocessable()->assertJsonApiValidationErrors([
            'current_password' => 'The current password field is required.',
            'password' => 'The password field is required.',
        ]);
    });

    it('returns 422 when the new password is not confirmed', function () {
        $user = Sanctum::actingAs(User::factory()->create(['password' => 'secret']));

        $response = $this->putJson(route('auth.password.update'), [
            'current_password' => 'secret',
            'password' => 'new-secret',
            'password_confirmation' => 'other-secret',
        ]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['password' => 'The password field confirmation does not match.']);
        expect(Hash::check('secret', $user->fresh()->password))->toBeTrue();
    });

    it('returns 429 after 5 attempts in a minute', function () {
        Sanctum::actingAs(User::factory()->create(['password' => 'secret']));
        $wrongAttempt = ['current_password' => 'wrong', 'password' => 'new-secret', 'password_confirmation' => 'new-secret'];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->putJson(route('auth.password.update'), $wrongAttempt);
        }

        $response = $this->putJson(route('auth.password.update'), $wrongAttempt);

        $response->assertTooManyRequests();
    });
});
