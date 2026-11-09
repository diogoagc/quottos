<?php

use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

/*
 * These tests pin the shape of the API's responses, which clients depend on: what each document and error holds,
 * not every case an endpoint handles (the endpoint tests cover those).
 */

beforeEach(function () {
    config(['app.debug' => false]);
});

describe('errors', function () {
    it('answers a JSON:API error object with the status as a string, its title and a detail', function (Closure $request, int $status, string $title, string $detail) {
        $response = $request($this);

        $response->assertStatus($status)
            ->assertHeader('Content-Type', 'application/vnd.api+json')
            ->assertExactJson(['errors' => [
                ['status' => (string) $status, 'title' => $title, 'detail' => $detail],
            ]]);
    })->with([
        'a filter the random quote refuses' => [
            fn ($test): TestResponse => $test->getJson(route('quotes.random', ['filter' => ['category' => 'any']])),
            400, 'Bad Request', 'Requested filter(s) `category` are not allowed. Allowed filter(s) are ``.',
        ],
        'no token' => [
            fn ($test): TestResponse => $test->getJson(route('quotes.index')),
            401, 'Unauthorized', 'Unauthenticated.',
        ],
        'an email that is not verified' => [
            function ($test): TestResponse {
                actingAsUnverifiedUser();

                return $test->getJson(route('quotes.index'));
            },
            403, 'Forbidden', 'Your email address is not verified.',
        ],
        'an altered verification link' => [
            function ($test): TestResponse {
                $user = actingAsUnverifiedUser();

                return $test->postJson(verificationUrl($user).'0');
            },
            403, 'Forbidden', 'Invalid signature.',
        ],
        'an action the policy refuses' => [
            function ($test): TestResponse {
                actingAsUser();

                return $test->patchJson(route('quotes.update', Quote::factory()->published()->create()), ['content' => 'Changed.']);
            },
            403, 'Forbidden', 'This action is unauthorized.',
        ],
        'a quote that is not published' => [
            function ($test): TestResponse {
                actingAsUser();

                return $test->getJson(route('quotes.show', Quote::factory()->rejected()->create()));
            },
            404, 'Not Found', 'Resource not found.',
        ],
        'a moderation of an edited revision' => [
            function ($test): TestResponse {
                actingAsAdmin();
                $quote = Quote::factory()->create();
                $quote->update(['content' => 'Edited.']);

                return $test->putJson(route('quotes.moderation.update', $quote), ['status' => 'approved', 'revision' => 1]);
            },
            409, 'Conflict', 'This quote has changed since revision 1. Review revision 2 before moderating it.',
        ],
        'a moderation of content that is not pending' => [
            function ($test): TestResponse {
                actingAsAdmin();

                return $test->putJson(route('authors.moderation.update', Author::factory()->approved()->create()), ['status' => 'rejected', 'revision' => 1]);
            },
            409, 'Conflict', 'Only a pending author can be moderated, and this one is approved.',
        ],
        'content past the quota' => [
            function ($test): TestResponse {
                $user = actingAsUser();
                ownContent($user, authors: 1000);

                return $test->postJson(route('categories.store'), ['name' => 'One too many']);
            },
            409, 'Conflict', 'An account can own at most 1000 quotes, authors and categories in total. Delete some before creating more.',
        ],
        'too many verification requests' => [
            function ($test): TestResponse {
                actingAsUnverifiedUser();
                for ($attempt = 1; $attempt <= 6; $attempt++) {
                    $test->postJson(route('auth.verification.send'));
                }

                return $test->postJson(route('auth.verification.send'));
            },
            429, 'Too Many Requests', 'Too Many Attempts.',
        ],
    ]);

    it('answers one error per failed rule, naming the body field it is about', function () {
        actingAsAdmin();

        $response = $this->putJson(route('quotes.moderation.update', Quote::factory()->create()), ['status' => 'pending']);

        $response->assertUnprocessable()->assertExactJson(['errors' => [
            ['status' => '422', 'title' => 'Unprocessable Content', 'detail' => 'The selected status is invalid.', 'source' => ['pointer' => '/status']],
            ['status' => '422', 'title' => 'Unprocessable Content', 'detail' => 'The revision field is required.', 'source' => ['pointer' => '/revision']],
        ]]);
    });

    it('keeps the Retry-After header on a 429 of the writes limiter', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();
        for ($request = 1; $request <= 30; $request++) {
            $this->patchJson(route('authors.update', $author), ['name' => "Author {$request}"]);
        }

        $response = $this->patchJson(route('authors.update', $author), ['name' => 'One too many']);

        $response->assertTooManyRequests()->assertHeader('Retry-After');
    });
});

describe('documents', function () {
    it('serves a random quote as a quote resource that always includes its author and categories', function () {
        $quote = Quote::factory()->published()->hasAttached(Category::factory()->approved())->create();

        $response = $this->getJson(route('quotes.random'));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.api+json')
            ->assertJsonPath('data.type', 'quotes')
            ->assertJsonPath('data.id', $quote->id)
            ->assertJsonStructure([
                'data' => [
                    'id', 'type',
                    'attributes' => ['content', 'status', 'revision', 'rejection_reason', 'moderated_at', 'created_at', 'updated_at'],
                    'relationships' => ['author' => ['data' => ['id', 'type']], 'categories' => ['data' => [['id', 'type']]]],
                ],
                'included' => [['id', 'type', 'attributes']],
            ])
            ->assertJsonPath('included.*.type', ['authors', 'categories']);
        expect(array_keys($response->json('data.attributes')))->toBe(['content', 'status', 'revision', 'rejection_reason', 'moderated_at', 'created_at', 'updated_at']);
    });

    it('answers a moderation with the moderated resource and its moderation attributes', function (string $routeName, Closure $model, string $type, array $attributes) {
        actingAsAdmin();

        $response = $this->putJson(route($routeName, $model()), ['status' => 'rejected', 'revision' => 1, 'rejection_reason' => 'Not suitable.']);

        $response->assertOk()
            ->assertJsonPath('data.type', $type)
            ->assertJsonPath('data.attributes.status', 'rejected')
            ->assertJsonPath('data.attributes.revision', 1)
            ->assertJsonPath('data.attributes.rejection_reason', 'Not suitable.');
        expect(array_keys($response->json('data.attributes')))->toBe($attributes)
            ->and($response->json('data.attributes.moderated_at'))->toBeString();
    })->with([
        'quote' => ['quotes.moderation.update', fn (): Quote => Quote::factory()->create(), 'quotes', ['content', 'status', 'revision', 'rejection_reason', 'moderated_at', 'created_at', 'updated_at']],
        'author' => ['authors.moderation.update', fn (): Author => Author::factory()->create(), 'authors', ['name', 'slug', 'status', 'revision', 'rejection_reason', 'moderated_at', 'created_at', 'updated_at']],
        'category' => ['categories.moderation.update', fn (): Category => Category::factory()->create(), 'categories', ['name', 'slug', 'status', 'revision', 'rejection_reason', 'moderated_at', 'created_at', 'updated_at']],
    ]);

    it('shows the account with its email, verification date and admin flag only to its owner', function () {
        $this->travelTo('2026-01-01 10:00:00');
        $user = Sanctum::actingAs(User::factory()->create(['name' => 'Jane Doe', 'email' => 'jane@example.com']));

        $response = $this->getJson(route('auth.me'));

        $response->assertOk()->assertExactJson(['data' => [
            'id' => $user->id,
            'type' => 'users',
            'attributes' => [
                'name' => 'Jane Doe',
                'email' => 'jane@example.com',
                'email_verified_at' => '2026-01-01T10:00:00.000000Z',
                'is_admin' => false,
                'created_at' => '2026-01-01T10:00:00.000000Z',
                'updated_at' => '2026-01-01T10:00:00.000000Z',
            ],
        ]]);
    });

    it('paginates lists with JSON:API links and the page metadata', function () {
        actingAsUser();
        Quote::factory()->count(3)->published()->create();

        $response = $this->getJson(route('quotes.index', ['per_page' => 2]));

        $response->assertOk()->assertJsonStructure([
            'data' => [['id', 'type', 'attributes']],
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['current_page', 'from', 'last_page', 'path', 'per_page', 'to', 'total'],
        ])->assertJsonPath('meta.total', 3)->assertJsonPath('meta.per_page', 2);
    });
});
