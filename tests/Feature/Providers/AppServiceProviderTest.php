<?php

use App\Models\Author;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;

describe('api docs', function () {
    it('lets a guest read the API docs in production', function () {
        $this->app->detectEnvironment(fn (): string => 'production');
        config(['scramble.cache.store' => 'array']);

        $response = $this->get(route('scramble.docs.ui'));

        $response->assertOk();
    });
});

describe('rate limiting', function () {
    it('returns 429 after 60 API requests in a minute', function () {
        actingAsUser();

        for ($request = 1; $request <= 60; $request++) {
            $this->getJson(route('authors.index'));
        }

        $response = $this->getJson(route('authors.index'));

        $response->assertTooManyRequests();
    });

    it('shares 5 password checks a minute between changing the password and deleting the account', function () {
        Sanctum::actingAs(User::factory()->create(['password' => 'secret']));

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->deleteJson(route('auth.me.destroy'), ['password' => 'wrong']);
        }

        $response = $this->putJson(route('auth.password.update'), [
            'current_password' => 'wrong',
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
        ]);

        $response->assertTooManyRequests();
    });

    it('shares 5 requests a minute per IP between requesting a reset token and resetting the password', function () {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson(route('auth.password.forgot'), ['email' => "user{$attempt}@example.com"]);
        }

        $response = $this->postJson(route('auth.password.reset'), [
            'token' => 'wrong-token',
            'email' => 'user6@example.com',
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
        ]);

        $response->assertTooManyRequests();
    });
});

describe('password reset mail', function () {
    it('carries the token and the reset endpoint instead of a link to a page', function () {
        $mail = (new ResetPassword('plain-token'))->toMail(User::factory()->make());

        expect($mail->actionUrl)->toBeNull()
            ->and($mail->introLines)->toContain('plain-token')
            ->and((string) $mail->render())->toContain('plain-token', route('auth.password.reset'));
    });
});

describe('password defaults', function () {
    it('accepts a short password outside production', function () {
        $validator = Validator::make(['password' => 'ab'], ['password' => Password::defaults()]);

        expect($validator->passes())->toBeTrue();
    });

    it('requires 12 characters with mixed case, numbers and symbols in production', function () {
        Http::preventStrayRequests();
        $this->app->detectEnvironment(fn (): string => 'production');

        $validator = Validator::make(['password' => 'password'], ['password' => Password::defaults()]);

        expect($validator->errors()->get('password'))->toBe([
            'The password field must be at least 12 characters.',
            'The password field must contain at least one uppercase and one lowercase letter.',
            'The password field must contain at least one symbol.',
            'The password field must contain at least one number.',
        ]);
    });
});

describe('strict models', function () {
    it('throws when a relationship is lazy loaded', function () {
        Quote::factory()->count(2)->create();

        $quote = Quote::query()->get()->first();

        expect(fn () => $quote->author)->toThrow(LazyLoadingViolationException::class);
    });

    it('throws when an attribute that is not fillable is mass assigned', function () {
        expect(fn () => new Author(['name' => 'Albert Einstein', 'created_by' => 1]))
            ->toThrow(MassAssignmentException::class);
    });
});
