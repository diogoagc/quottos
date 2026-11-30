<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportException;

it('creates a user and returns it with a bearer token', function () {
    $response = $this->postJson(route('auth.register'), [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => 'secret',
        'password_confirmation' => 'secret',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.attributes.email', 'jane@example.com')
        ->assertJsonPath('meta.token_type', 'Bearer')
        ->assertHeader('Cache-Control', 'no-store, private');
    expect($response->json('meta.token'))->toBeString()->not->toBeEmpty();
    $this->assertDatabaseHas('users', ['name' => 'Jane Doe', 'email' => 'jane@example.com']);
});

it('creates an unverified user and emails them a verification link', function () {
    Notification::fake();

    $response = $this->postJson(route('auth.register'), [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => 'secret',
        'password_confirmation' => 'secret',
    ]);

    $response->assertCreated()->assertJsonPath('data.attributes.email_verified_at', null);
    $user = User::query()->where('email', 'jane@example.com')->sole();
    expect($user->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('still returns the user with their token, and reports the failure, when the verification email cannot be sent', function () {
    Exceptions::fake();
    Event::listen(NotificationSending::class, fn () => throw new TransportException('The mail server is down.'));

    $response = $this->postJson(route('auth.register'), [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => 'secret',
        'password_confirmation' => 'secret',
    ]);

    $response->assertCreated();
    expect($response->json('meta.token'))->toBeString()->not->toBeEmpty();
    $this->assertDatabaseHas('users', ['email' => 'jane@example.com']);
    Exceptions::assertReported(TransportException::class);
});

it('gives a token that can verify the email but not use the rest of the API yet', function () {
    Notification::fake();
    $token = $this->postJson(route('auth.register'), [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => 'secret',
        'password_confirmation' => 'secret',
    ])->json('meta.token');
    $user = User::query()->where('email', 'jane@example.com')->sole();

    $this->withToken($token)->getJson(route('quotes.index'))->assertForbidden();
    $this->withToken($token)->postJson(verificationUrl($user))->assertNoContent();
    $this->withToken($token)->getJson(route('quotes.index'))->assertOk();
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

    $response->assertUnprocessable()->assertJsonApiValidationErrors([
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
        ->assertJsonApiValidationErrors(['email' => 'The email has already been taken.']);
});

it('returns 422 when the password confirmation does not match', function () {
    $response = $this->postJson(route('auth.register'), [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => 'secret',
        'password_confirmation' => 'different',
    ]);

    $response->assertUnprocessable()
        ->assertJsonApiValidationErrors(['password' => 'The password field confirmation does not match.']);
    $this->assertDatabaseEmpty('users');
});

it('returns 429 after 5 attempts in a minute', function () {
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->postJson(route('auth.register'), []);
    }

    $response = $this->postJson(route('auth.register'), []);

    $response->assertTooManyRequests();
});

it('returns 429 after 20 attempts in an hour', function () {
    for ($attempt = 1; $attempt <= 20; $attempt++) {
        $this->postJson(route('auth.register'), []);
        $this->travel(13)->seconds();
    }

    $response = $this->postJson(route('auth.register'), []);

    $response->assertTooManyRequests();
});
