<?php

use App\Models\User;

describe('store', function () {
    it('returns the user with a bearer token when the credentials are correct', function () {
        $user = User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret']);

        $response = $this->postJson(route('auth.login'), ['email' => 'jane@example.com', 'password' => 'secret']);

        $response->assertOk()
            ->assertJsonPath('data.id', (string) $user->id)
            ->assertJsonPath('data.attributes.email', 'jane@example.com')
            ->assertJsonPath('meta.token_type', 'Bearer')
            ->assertHeader('Cache-Control', 'no-store, private');
        expect($user->tokens()->count())->toBe(1);
    });

    it('accepts the email in any case', function () {
        User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret']);

        $response = $this->postJson(route('auth.login'), ['email' => 'JANE@Example.com', 'password' => 'secret']);

        $response->assertOk();
    });

    it('returns 422 when the credentials are wrong', function (string $email, string $password) {
        User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret']);

        $response = $this->postJson(route('auth.login'), ['email' => $email, 'password' => $password]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['email' => 'The provided credentials are incorrect.']);
    })->with([
        'wrong password' => ['jane@example.com', 'wrong'],
        'unknown email' => ['john@example.com', 'secret'],
    ]);

    it('returns 422 when the account was deleted', function () {
        User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret'])->delete();

        $response = $this->postJson(route('auth.login'), ['email' => 'jane@example.com', 'password' => 'secret']);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['email' => 'The provided credentials are incorrect.']);
    });

    it('returns 422 when the email and password are missing', function () {
        $response = $this->postJson(route('auth.login'), []);

        $response->assertUnprocessable()->assertJsonApiValidationErrors([
            'email' => 'The email field is required.',
            'password' => 'The password field is required.',
        ]);
    });

    it('returns 429 after 5 attempts in a minute for the same email', function () {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson(route('auth.login'), ['email' => 'jane@example.com', 'password' => 'wrong']);
        }

        $response = $this->postJson(route('auth.login'), ['email' => 'jane@example.com', 'password' => 'wrong']);

        $response->assertTooManyRequests();
    });

    it('returns 429 after 20 attempts in a minute from the same IP, whatever the email', function () {
        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->postJson(route('auth.login'), ['email' => "user{$attempt}@example.com", 'password' => 'wrong']);
        }

        $response = $this->postJson(route('auth.login'), ['email' => 'jane@example.com', 'password' => 'wrong']);

        $response->assertTooManyRequests();
    });

    it('returns 429 after 50 attempts in an hour for the same email, whatever the IP', function () {
        for ($ip = 1; $ip <= 10; $ip++) {
            for ($attempt = 1; $attempt <= 5; $attempt++) {
                $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$ip}"])
                    ->postJson(route('auth.login'), ['email' => 'jane@example.com', 'password' => 'wrong']);
            }
        }

        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->postJson(route('auth.login'), ['email' => 'jane@example.com', 'password' => 'wrong']);

        $response->assertTooManyRequests();
    });
});

describe('destroy', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->postJson(route('auth.logout'));

        $response->assertUnauthorized();
    });

    it('revokes the token used for the request', function () {
        $user = User::factory()->create();
        $token = $user->createToken('auth_token')->plainTextToken;

        $response = $this->withToken($token)->postJson(route('auth.logout'));

        $response->assertNoContent();
        expect($user->tokens()->exists())->toBeFalse();
    });

    it('keeps the tokens the user has on other devices', function () {
        $user = User::factory()->create();
        $token = $user->createToken('auth_token')->plainTextToken;
        $user->createToken('other_device');

        $response = $this->withToken($token)->postJson(route('auth.logout'));

        $response->assertNoContent();
        expect($user->tokens()->pluck('name')->all())->toBe(['other_device']);
    });
});
