<?php

use App\Models\User;

describe('register', function () {
    it('creates a user and returns it with a bearer token', function () {
        $response = $this->postJson(route('auth.register'), [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'secret',
            'password_confirmation' => 'secret',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.attributes.email', 'jane@example.com')
            ->assertJsonPath('meta.token_type', 'Bearer');
        expect($response->json('meta.token'))->toBeString()->not->toBeEmpty();
        $this->assertDatabaseHas('users', ['name' => 'Jane Doe', 'email' => 'jane@example.com']);
    });

    it('stores the email in lowercase', function () {
        $response = $this->postJson(route('auth.register'), [
            'name' => 'Jane Doe',
            'email' => 'Jane@Example.com',
            'password' => 'secret',
            'password_confirmation' => 'secret',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('users', ['email' => 'jane@example.com']);
    });

    it('does not let a user register as an admin', function () {
        $response = $this->postJson(route('auth.register'), [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'secret',
            'password_confirmation' => 'secret',
            'is_admin' => true,
        ]);

        $response->assertCreated()->assertJsonPath('data.attributes.is_admin', false);
        expect(User::query()->sole()->isAdmin())->toBeFalse();
    });

    it('returns 422 when the name, email and password are missing', function () {
        $response = $this->postJson(route('auth.register'), []);

        $response->assertUnprocessable()->assertJsonValidationErrors([
            'name' => 'The name field is required.',
            'email' => 'The email field is required.',
            'password' => 'The password field is required.',
        ]);
    });

    it('returns 422 when the email is already taken, whatever its case', function () {
        User::factory()->create(['email' => 'jane@example.com']);

        $response = $this->postJson(route('auth.register'), [
            'name' => 'Jane Doe',
            'email' => 'JANE@example.com',
            'password' => 'secret',
            'password_confirmation' => 'secret',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'The email has already been taken.']);
    });

    it('returns 422 when the password confirmation does not match', function () {
        $response = $this->postJson(route('auth.register'), [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'secret',
            'password_confirmation' => 'different',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['password' => 'The password field confirmation does not match.']);
        $this->assertDatabaseEmpty('users');
    });

    it('returns 429 after 5 attempts in a minute', function () {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson(route('auth.register'), []);
        }

        $response = $this->postJson(route('auth.register'), []);

        $response->assertTooManyRequests();
    });
});

describe('login', function () {
    it('returns the user with a bearer token when the credentials are correct', function () {
        $user = User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret']);

        $response = $this->postJson(route('auth.login'), ['email' => 'jane@example.com', 'password' => 'secret']);

        $response->assertOk()
            ->assertJsonPath('data.id', (string) $user->id)
            ->assertJsonPath('meta.token_type', 'Bearer');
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
            ->assertJsonValidationErrors(['email' => 'The provided credentials are incorrect.']);
    })->with([
        'wrong password' => ['jane@example.com', 'wrong'],
        'unknown email' => ['john@example.com', 'secret'],
    ]);

    it('returns 422 when the email and password are missing', function () {
        $response = $this->postJson(route('auth.login'), []);

        $response->assertUnprocessable()->assertJsonValidationErrors([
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
});

describe('me', function () {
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
});

describe('logout', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->postJson(route('auth.logout'));

        $response->assertUnauthorized();
    });

    it('revokes the token used for the request', function () {
        $user = User::factory()->create();
        $token = $user->createToken('auth_token')->plainTextToken;

        $response = $this->withToken($token)->postJson(route('auth.logout'));

        $response->assertOk()->assertJsonPath('message', 'Logged out successfully.');
        expect($user->tokens()->exists())->toBeFalse();
    });

    it('keeps the tokens the user has on other devices', function () {
        $user = User::factory()->create();
        $token = $user->createToken('auth_token')->plainTextToken;
        $user->createToken('other_device');

        $response = $this->withToken($token)->postJson(route('auth.logout'));

        $response->assertOk();
        expect($user->tokens()->pluck('name')->all())->toBe(['other_device']);
    });
});
