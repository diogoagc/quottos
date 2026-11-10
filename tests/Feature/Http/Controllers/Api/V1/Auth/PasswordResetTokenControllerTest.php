<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    Notification::fake();
});

describe('store', function () {
    it('emails the user a valid password reset token', function () {
        $user = User::factory()->create(['email' => 'jane@example.com']);

        $response = $this->postJson(route('auth.password.forgot'), ['email' => 'jane@example.com']);

        $response->assertNoContent();
        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            fn (ResetPassword $notification): bool => Password::tokenExists($user, $notification->token),
        );
    });

    it('sends the reset endpoint on APP_URL, whatever host and scheme the request came with', function () {
        $user = User::factory()->create(['email' => 'jane@example.com']);

        $response = $this->postJson('https://evil.example'.route('auth.password.forgot', absolute: false), ['email' => 'jane@example.com']);

        $response->assertNoContent();
        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            fn (ResetPassword $notification): bool => in_array(
                'Send it with your email, a new password and its confirmation to POST '.config('app.url').'/api/v1/auth/reset-password.',
                $notification->toMail($user)->introLines,
                true,
            ),
        );
    });

    it('accepts the email in any case', function () {
        $user = User::factory()->create(['email' => 'jane@example.com']);

        $response = $this->postJson(route('auth.password.forgot'), ['email' => 'JANE@Example.com']);

        $response->assertNoContent();
        Notification::assertSentTo($user, ResetPassword::class);
    });

    it('returns 204 without sending anything when no account has the email', function () {
        $response = $this->postJson(route('auth.password.forgot'), ['email' => 'john@example.com']);

        $response->assertNoContent();
        Notification::assertNothingSent();
    });

    it('returns 204 without sending another token when one was sent less than a minute ago', function () {
        $user = User::factory()->create(['email' => 'jane@example.com']);
        $this->postJson(route('auth.password.forgot'), ['email' => 'jane@example.com']);

        $response = $this->postJson(route('auth.password.forgot'), ['email' => 'jane@example.com']);

        $response->assertNoContent();
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    });

    it('returns 422 when the email is missing or invalid', function (array $payload, string $message) {
        $response = $this->postJson(route('auth.password.forgot'), $payload);

        $response->assertUnprocessable()->assertJsonApiValidationErrors(['email' => $message]);
    })->with([
        'missing' => [[], 'The email field is required.'],
        'not an email' => [['email' => 'jane'], 'The email field must be a valid email address.'],
        'not a string' => [['email' => ['jane@example.com']], 'The email field must be a string.'],
    ]);

    it('returns 429 after 5 requests in a minute', function () {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson(route('auth.password.forgot'), ['email' => "user{$attempt}@example.com"]);
        }

        $response = $this->postJson(route('auth.password.forgot'), ['email' => 'user6@example.com']);

        $response->assertTooManyRequests();
    });
});
