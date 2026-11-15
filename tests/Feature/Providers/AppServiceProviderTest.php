<?php

use App\Models\Author;
use App\Models\Quote;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;

describe('api docs', function () {
    it('lets a guest read the API docs in production', function () {
        $this->app->detectEnvironment(fn (): string => 'production');
        config(['scramble.cache.store' => 'array']);

        $response = $this->get(route('scramble.docs.ui'));

        $response->assertOk();
    });

    it('documents every error response as JSON:API error objects', function () {
        config(['scramble.cache.store' => 'array']);

        $document = $this->getJson(route('scramble.docs.document'))->json();

        $errorContents = collect($document['paths'])
            ->flatMap(fn (array $operations): array => array_values($operations))
            ->flatMap(fn (array $operation): array => collect($operation['responses'])
                ->filter(fn (array $response, int|string $code): bool => (int) $code >= 400)
                ->map(fn (array $response): array => isset($response['$ref'])
                    ? data_get($document, str_replace('/', '.', Str::after($response['$ref'], '#/')))['content']
                    : $response['content'])
                ->values()
                ->all())
            ->unique()
            ->values()
            ->all();

        expect($errorContents)->toBe([
            ['application/vnd.api+json' => ['schema' => ['$ref' => '#/components/schemas/JsonApiErrors']]],
        ]);
        expect($document['components']['schemas']['JsonApiErrors']['properties']['errors']['items']['required'])
            ->toBe(['status', 'title', 'detail']);
    });

    it('documents a 429 with a Retry-After header on every operation', function () {
        config(['scramble.cache.store' => 'array']);

        $document = $this->getJson(route('scramble.docs.document'))->json();

        $retryAfterHeaders = collect($document['paths'])
            ->flatMap(fn (array $operations): array => array_values($operations))
            ->map(fn (array $operation): ?array => $operation['responses']['429']['headers']['Retry-After'] ?? null);

        expect($retryAfterHeaders)->not->toBeEmpty()->each->toBeArray();
    });

    it('documents a 400 on the lists whose filters and sorts are checked, and only there', function () {
        config(['scramble.cache.store' => 'array']);

        $response = $this->getJson(route('scramble.docs.document'));

        expect($response->json('paths./quotes.get.responses'))->toHaveKey('400');
        expect($response->json('paths./quotes/random.get.responses'))->toHaveKey('400');
        expect($response->json('paths./quotes/{quote}.get.responses'))->not->toHaveKey('400');
    });

    it('documents the 403 of an unverified email on the routes that need a verified one, and only there', function () {
        config(['scramble.cache.store' => 'array']);

        $response = $this->getJson(route('scramble.docs.document'));

        expect($response->json('paths./quotes.post.responses.403.description'))->toBe('You may not do this, or your email address is not verified yet.')
            ->and($response->json('paths./quotes.post.responses.403.content'))->toHaveKey('application/vnd.api+json')
            ->and($response->json('paths./auth/user.get.responses'))->not->toHaveKey('403');
    });

    it('documents the password of DELETE /auth/user in the JSON body, not in the query', function () {
        config(['scramble.cache.store' => 'array']);

        $response = $this->getJson(route('scramble.docs.document'));

        expect($response->json('paths./auth/user.delete.requestBody.content.application/json.schema.required'))->toBe(['password']);
        expect(collect($response->json('paths./auth/user.delete.parameters'))->pluck('name'))->not->toContain('password');
    });
});

describe('commands', function () {
    it('refuses to seed the database in production, even with --force', function () {
        $this->app->detectEnvironment(fn (): string => 'production');
        (fn () => $this->configureCommands())->call($this->app->getProvider(AppServiceProvider::class));

        $this->artisan('db:seed', ['--force' => true])
            ->expectsOutputToContain('This command is prohibited from running in this environment.')
            ->assertFailed();

        expect(User::query()->exists())->toBeFalse();
    });
});

describe('health check', function () {
    it('answers 200 on /up when the database can be read', function () {
        $response = $this->getJson('/up');

        $response->assertOk()->assertExactJson(['status' => 'up']);
    });

    it('answers 500 on /up and reports the error when the database cannot be read', function () {
        Exceptions::fake();
        config([
            'app.debug' => false,
            'database.connections.missing' => [...config('database.connections.sqlite'), 'database' => storage_path('framework/testing/missing.sqlite')],
            'database.default' => 'missing',
        ]);

        $response = $this->getJson('/up');

        $response->assertInternalServerError()->assertExactJson(['status' => 'down']);
        Exceptions::assertReported(QueryException::class);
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

    it('allows 30 writes a minute per user, without slowing their reads down', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();

        for ($request = 1; $request <= 30; $request++) {
            $this->patchJson(route('authors.update', $author), ['name' => "Author {$request}"])->assertOk();
        }

        $this->patchJson(route('authors.update', $author), ['name' => 'One too many'])->assertTooManyRequests();
        $this->deleteJson(route('authors.destroy', $author))->assertTooManyRequests();
        $this->getJson(route('authors.show', $author))->assertOk();
    });

    it('counts the writes of each user apart', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();
        for ($request = 1; $request <= 30; $request++) {
            $this->patchJson(route('authors.update', $author), ['name' => "Author {$request}"]);
        }

        $otherUser = actingAsUser();
        $othersAuthor = Author::factory()->for($otherUser, 'creator')->create();

        $this->patchJson(route('authors.update', $othersAuthor), ['name' => 'Ada Lovelace'])->assertOk();
    });

    it('shares 6 requests a minute between asking for a verification link and using one', function () {
        Notification::fake();
        $user = actingAsUnverifiedUser();

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->postJson(route('auth.verification.send'));
        }

        $response = $this->postJson(verificationUrl($user));

        $response->assertTooManyRequests();
    });

    it('does not count changing the account\'s name against the verification limit', function () {
        Notification::fake();
        actingAsUnverifiedUser();

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->patchJson(route('auth.me.update'), ['name' => "Jane {$attempt}"]);
        }

        $response = $this->postJson(route('auth.verification.send'));

        $response->assertNoContent();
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

describe('email verification mail', function () {
    it('carries a signed link to the verification endpoint and asks for a POST, instead of a button to a page', function () {
        $user = User::factory()->unverified()->create();

        $mail = (new VerifyEmail)->toMail($user);

        expect($mail->actionUrl)->toBeNull()
            ->and(collect($mail->introLines)->first(fn (string $line): bool => str_starts_with($line, route('auth.verification.verify', [$user->id, hash('sha256', $user->email)]))))
            ->toContain('signature=', 'expires=')
            ->and((string) $mail->render())->toContain('POST', route('auth.verification.send'));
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

    it('accepts a strong password in production without asking an external service whether it leaked', function () {
        Http::fake();
        $this->app->detectEnvironment(fn (): string => 'production');

        $validator = Validator::make(['password' => 'Correct-Horse-42!'], ['password' => Password::defaults()]);

        expect($validator->passes())->toBeTrue();
        Http::assertNothingSent();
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
