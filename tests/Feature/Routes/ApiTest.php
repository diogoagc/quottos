<?php

use App\Http\Middleware\EnsureEmailIsVerified;
use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/**
 * Every method and URI of the API routes the callback keeps, without HEAD.
 *
 * @param  Closure(RoutingRoute): bool  $keep
 * @return Collection<int, array{method: string, uri: string, name: string|null}>
 */
function apiEndpoints(Closure $keep): Collection
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => Str::startsWith($route->uri(), 'v1/'))
        ->filter($keep)
        ->flatMap(fn (RoutingRoute $route): array => collect($route->methods())
            ->reject(fn (string $method): bool => $method === 'HEAD')
            ->map(fn (string $method): array => ['method' => $method, 'uri' => $route->uri(), 'name' => $route->getName()])
            ->all())
        ->values();
}

/**
 * The URI with each `{parameter}` replaced by its value, or by a random id.
 *
 * @param  array<string, string>  $parameters
 */
function fillUri(string $uri, array $parameters = []): string
{
    return preg_replace_callback(
        '/\{(\w+)\??\}/',
        fn (array $match): string => $parameters[$match[1]] ?? (string) Str::uuid7(),
        $uri,
    );
}

describe('guest', function () {
    it('serves the API at /v1, without an /api prefix', function () {
        Quote::factory()->published()->create();

        expect(route('quotes.random', absolute: false))->toBe('/v1/quotes/random');
        $this->getJson('api/v1/quotes/random')->assertNotFound();
    });

    it('reaches the endpoints that register, log in and reset a password', function (string $routeName) {
        $response = $this->postJson(route($routeName));

        $response->assertUnprocessable();
    })->with(['auth.register', 'auth.login', 'auth.password.forgot', 'auth.password.reset']);

    it('gets a random quote, always a published one', function () {
        $published = Quote::factory()->published()->create();
        Quote::factory()->create();
        Quote::factory()->rejected()->create();
        Quote::factory()->approved()->create();

        $response = $this->getJson(route('quotes.random'));

        $response->assertOk()->assertJsonPath('data.id', $published->id);
    });

    it('cannot filter the random quote', function () {
        Quote::factory()->published()->create();

        $response = $this->getJson(route('quotes.random', ['filter' => ['category' => (string) Str::uuid7()]]));

        $response->assertBadRequest();
    });

    it('needs a token for every other endpoint: no quote list or quote, no author or category, no account or admin endpoint', function () {
        $statuses = apiEndpoints(fn (RoutingRoute $route): bool => in_array('auth:sanctum', $route->gatherMiddleware(), true))
            ->mapWithKeys(fn (array $endpoint): array => [
                "{$endpoint['method']} {$endpoint['uri']}" => $this->json($endpoint['method'], url(fillUri($endpoint['uri'])))->status(),
            ]);

        expect($statuses)->not->toBeEmpty()
            ->and($statuses->reject(fn (int $status): bool => $status === 401)->all())->toBe([]);
    });

    it('can reach no endpoint without a token but registering, logging in, resetting a password and the random quote', function () {
        $public = apiEndpoints(fn (RoutingRoute $route): bool => ! in_array('auth:sanctum', $route->gatherMiddleware(), true))
            ->pluck('name')
            ->sort()
            ->values()
            ->all();

        expect($public)->toBe([
            'auth.login',
            'auth.password.forgot',
            'auth.password.reset',
            'auth.register',
            'quotes.random',
        ]);
    });
});

describe('unverified user', function () {
    it('reaches only what verifying the email needs', function (string $method, string $routeName, array $body, int $status) {
        actingAsUnverifiedUser();

        $response = $this->json($method, route($routeName), $body);

        $response->assertStatus($status);
    })->with([
        'show the account' => ['GET', 'auth.me', [], 200],
        'fix the email' => ['PATCH', 'auth.me.update', ['email' => 'fixed@example.com'], 200],
        'ask for a verification link' => ['POST', 'auth.verification.send', [], 204],
        'log out' => ['POST', 'auth.logout', [], 204],
        'log out everywhere' => ['POST', 'auth.logout-all', [], 204],
    ]);

    it('verifies the email with the link it was sent', function () {
        $user = actingAsUnverifiedUser();

        $this->postJson(verificationUrl($user))->assertNoContent();

        expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    });

    it('is refused every other endpoint with a 403, even on its own content', function () {
        $user = actingAsUnverifiedUser();
        $author = Author::factory()->for($user, 'creator')->create();
        $category = Category::factory()->for($user, 'creator')->create();
        $quote = Quote::factory()->for($user, 'creator')->for($author)->create();
        $parameters = ['author' => $author->id, 'category' => $category->id, 'quote' => $quote->id, 'user' => $user->id];

        $statuses = apiEndpoints(fn (RoutingRoute $route): bool => in_array(EnsureEmailIsVerified::class, Route::gatherRouteMiddleware($route), true))
            ->mapWithKeys(fn (array $endpoint): array => [
                "{$endpoint['method']} {$endpoint['uri']}" => $this->json($endpoint['method'], url(fillUri($endpoint['uri'], $parameters)))->status(),
            ]);

        expect($statuses)->not->toBeEmpty()
            ->and($statuses->reject(fn (int $status): bool => $status === 403)->all())->toBe([]);
    });
});

describe('verified user', function () {
    it('lists the quotes and filters them by author and creator', function () {
        actingAsUser();
        $creator = User::factory()->create();
        $quote = Quote::factory()->for($creator, 'creator')->published()->create();
        Quote::factory()->published()->create();

        $this->getJson(route('quotes.index'))->assertOk()->assertJsonCount(2, 'data');
        $this->getJson(route('quotes.index', ['filter' => ['author' => $quote->author_id]]))->assertOk()->assertJsonPath('data.*.id', [$quote->id]);
        $this->getJson(route('quotes.index', ['filter' => ['creator' => $creator->id]]))->assertOk()->assertJsonPath('data.*.id', [$quote->id]);
    });

    it('manages their own quotes, authors and categories', function () {
        actingAsUser();

        $authorId = $this->postJson(route('authors.store'), ['name' => 'Albert Einstein'])->assertCreated()->json('data.id');
        $categoryId = $this->postJson(route('categories.store'), ['name' => 'Science'])->assertCreated()->json('data.id');
        $quoteId = $this->postJson(route('quotes.store'), [
            'content' => 'Imagination is more important than knowledge.',
            'author_id' => $authorId,
            'categories' => [$categoryId],
        ])->assertCreated()->json('data.id');

        $this->patchJson(route('authors.update', $authorId), ['name' => 'A. Einstein'])->assertOk();
        $this->patchJson(route('categories.update', $categoryId), ['name' => 'Physics'])->assertOk();
        $this->patchJson(route('quotes.update', $quoteId), ['content' => 'Imagination is everything.'])->assertOk();

        $this->deleteJson(route('quotes.destroy', $quoteId))->assertNoContent();
        $this->deleteJson(route('authors.destroy', $authorId))->assertNoContent();
        $this->deleteJson(route('categories.destroy', $categoryId))->assertNoContent();
    });

    it('sees their own content whatever its status', function () {
        $user = actingAsUser();
        $authors = [
            Author::factory()->for($user, 'creator')->create(),
            Author::factory()->for($user, 'creator')->approved()->create(),
            Author::factory()->for($user, 'creator')->rejected()->create(),
        ];
        $categories = [
            Category::factory()->for($user, 'creator')->create(),
            Category::factory()->for($user, 'creator')->approved()->create(),
            Category::factory()->for($user, 'creator')->rejected()->create(),
        ];
        $quotes = [
            Quote::factory()->for($user, 'creator')->for($authors[0])->create(),
            Quote::factory()->for($user, 'creator')->for($authors[0])->approved()->create(),
            Quote::factory()->for($user, 'creator')->for($authors[0])->rejected()->create(),
        ];

        foreach ($quotes as $quote) {
            $this->getJson(route('quotes.show', $quote))->assertOk();
        }
        foreach ($authors as $author) {
            $this->getJson(route('authors.show', $author))->assertOk();
        }
        foreach ($categories as $category) {
            $this->getJson(route('categories.show', $category))->assertOk();
        }
        $this->getJson(route('quotes.index'))->assertOk()->assertJsonCount(3, 'data');
        $this->getJson(route('authors.index'))->assertOk()->assertJsonCount(3, 'data');
        $this->getJson(route('categories.index'))->assertOk()->assertJsonCount(3, 'data');
    });

    it('sees the published quotes of other users, and none of their other quotes', function () {
        actingAsUser();
        $published = Quote::factory()->published()->create();
        $pending = Quote::factory()->create();
        $rejected = Quote::factory()->rejected()->create();
        $withPendingAuthor = Quote::factory()->approved()->create();

        $this->getJson(route('quotes.index'))->assertOk()->assertJsonPath('data.*.id', [$published->id]);
        $this->getJson(route('quotes.show', $published))->assertOk();
        foreach ([$pending, $rejected, $withPendingAuthor] as $hidden) {
            $this->getJson(route('quotes.show', $hidden))->assertNotFound();
        }
    });

    it('cannot see the authors and categories of other users, even approved ones', function () {
        actingAsUser();
        $author = Author::factory()->approved()->create();
        $category = Category::factory()->approved()->create();

        $this->getJson(route('authors.show', $author))->assertNotFound();
        $this->getJson(route('categories.show', $category))->assertNotFound();
        $this->getJson(route('authors.index'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(route('categories.index'))->assertOk()->assertJsonCount(0, 'data');
    });

    it('cannot change the content of other users', function () {
        actingAsUser();
        $published = Quote::factory()->published()->create();
        $hidden = Quote::factory()->create();
        $author = Author::factory()->approved()->create();
        $category = Category::factory()->create();

        $this->patchJson(route('quotes.update', $published), ['content' => 'Changed.'])->assertForbidden();
        $this->deleteJson(route('quotes.destroy', $published))->assertForbidden();
        $this->patchJson(route('quotes.update', $hidden), ['content' => 'Changed.'])->assertNotFound();
        $this->patchJson(route('authors.update', $author), ['name' => 'Changed'])->assertNotFound();
        $this->deleteJson(route('categories.destroy', $category))->assertNotFound();
    });

    it('cannot moderate, not even their own content', function (string $routeName, Closure $model) {
        $user = actingAsUser();

        $response = $this->putJson(route($routeName, $model($user)), ['status' => 'approved', 'revision' => 1]);

        $response->assertForbidden();
    })->with([
        'own quote' => ['quotes.moderation.update', fn (User $user): Quote => Quote::factory()->for($user, 'creator')->create()],
        'own author' => ['authors.moderation.update', fn (User $user): Author => Author::factory()->for($user, 'creator')->create()],
        'own category' => ['categories.moderation.update', fn (User $user): Category => Category::factory()->for($user, 'creator')->create()],
        'published quote of another user' => ['quotes.moderation.update', fn (): Quote => Quote::factory()->published()->create()],
    ]);

    it('cannot administer users', function () {
        $user = actingAsUser();
        $otherUser = User::factory()->create();

        $this->getJson(route('users.index'))->assertForbidden();
        $this->getJson(route('users.show', $otherUser))->assertForbidden();
        $this->patchJson(route('users.update', $user), ['is_admin' => true])->assertForbidden();
        $this->deleteJson(route('users.destroy', $otherUser))->assertForbidden();
        $this->getJson(route('users.show', $user))->assertOk();
        expect($user->fresh()->isAdmin())->toBeFalse();
    });
});

describe('admin', function () {
    it('sees and changes the content of every user, published or not', function () {
        actingAsAdmin();
        $quote = Quote::factory()->rejected()->create();
        $author = Author::factory()->create();
        $category = Category::factory()->create();

        $this->getJson(route('quotes.show', $quote))->assertOk();
        $this->getJson(route('authors.show', $author))->assertOk();
        $this->getJson(route('categories.index'))->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson(route('quotes.update', $quote), ['content' => 'Edited by an admin.'])->assertOk();
        $this->patchJson(route('authors.update', $author), ['name' => 'Renamed by an admin'])->assertOk();
        $this->deleteJson(route('categories.destroy', $category))->assertNoContent();
        $this->deleteJson(route('quotes.destroy', $quote))->assertNoContent();
    });

    it('moderates the content of other users', function (string $routeName, Closure $model) {
        actingAsAdmin();

        $response = $this->putJson(route($routeName, $model()), ['status' => 'approved', 'revision' => 1]);

        $response->assertOk()->assertJsonPath('data.attributes.status', 'approved');
    })->with([
        'quote' => ['quotes.moderation.update', fn (): Quote => Quote::factory()->create()],
        'author' => ['authors.moderation.update', fn (): Author => Author::factory()->create()],
        'category' => ['categories.moderation.update', fn (): Category => Category::factory()->create()],
    ]);

    it('administers users', function () {
        actingAsAdmin();
        $user = User::factory()->create();

        $this->getJson(route('users.index'))->assertOk()->assertJsonCount(2, 'data');
        $this->getJson(route('users.show', $user))->assertOk()->assertJsonPath('data.attributes.email', $user->email);
        $this->patchJson(route('users.update', $user), ['is_admin' => true])->assertOk()->assertJsonPath('data.attributes.is_admin', true);
        $this->patchJson(route('users.update', $user), ['is_admin' => false])->assertOk();
        $this->deleteJson(route('users.destroy', $user))->assertNoContent();
    });

    it('cannot leave the application without an admin', function () {
        $admin = Sanctum::actingAs(User::factory()->admin()->create(['password' => 'secret']));

        $this->patchJson(route('users.update', $admin), ['is_admin' => false])->assertConflict();
        $this->deleteJson(route('users.destroy', $admin))->assertConflict();
        $this->deleteJson(route('auth.me.destroy'), ['password' => 'secret'])->assertConflict();
        expect($admin->fresh()->isAdmin())->toBeTrue();
    });
});
