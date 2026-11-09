<?php

use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use App\Models\QuoteServe;
use App\Models\User;
use Illuminate\Support\Str;

it('returns a published quote with its author and categories to a guest', function () {
    $this->travelTo('2026-01-01 10:00:00');
    $creator = User::factory()->create();
    $author = Author::factory()->for($creator, 'creator')->approved()->create();
    $category = Category::factory()->for($creator, 'creator')->approved()->create();
    $quote = Quote::factory()
        ->for($creator, 'creator')
        ->for($author)
        ->approved()
        ->hasAttached($category)
        ->create(['content' => 'To be, or not to be.']);

    $response = $this->getJson(route('quotes.random'));

    $response->assertOk()
        ->assertJsonPath('data.id', (string) $quote->id)
        ->assertJsonPath('data.attributes', [
            'content' => 'To be, or not to be.',
            'status' => 'approved',
            'revision' => 1,
            'rejection_reason' => null,
            'moderated_at' => '2026-01-01T10:00:00.000000Z',
            'created_at' => '2026-01-01T10:00:00.000000Z',
            'updated_at' => '2026-01-01T10:00:00.000000Z',
        ])
        ->assertJsonPath('data.relationships.author.data', ['id' => (string) $author->id, 'type' => 'authors'])
        ->assertJsonPath('data.relationships.categories.data', [['id' => (string) $category->id, 'type' => 'categories']])
        ->assertJsonPath('included.*.id', [(string) $author->id, (string) $category->id]);
});

it('never returns a quote that is not published, to a guest or to its own creator', function (bool $asCreator) {
    $creator = User::factory()->create();
    Quote::factory()->for($creator, 'creator')->create();
    Quote::factory()->for($creator, 'creator')->rejected()->create();
    Quote::factory()->for($creator, 'creator')->approved()->create();
    Quote::factory()->for($creator, 'creator')->published()->hasAttached(Category::factory()->for($creator, 'creator'))->create();

    $response = $asCreator
        ? $this->actingAs($creator, 'sanctum')->getJson(route('quotes.random'))
        : $this->getJson(route('quotes.random'));

    $response->assertNotFound();
})->with([
    'guest' => false,
    'creator' => true,
]);

it('returns a published quote to a logged-in user too', function () {
    actingAsUser();
    $quote = Quote::factory()->published()->create();

    $response = $this->getJson(route('quotes.random'));

    $response->assertOk()->assertJsonPath('data.id', (string) $quote->id);
});

it('returns 404 when there are no quotes', function () {
    $response = $this->getJson(route('quotes.random'));

    $response->assertNotFound();
});

it('returns 400 when a filter is sent, whoever asks', function (array $filter, bool $loggedIn) {
    if ($loggedIn) {
        actingAsUser();
    }
    $category = Category::factory()->approved()->create();
    Quote::factory()->published()->hasAttached($category)->create();

    $response = $this->getJson(route('quotes.random', ['filter' => $filter]));

    $response->assertBadRequest();
})->with([
    'category' => [['category' => (string) Str::uuid7()]],
    'author' => [['author' => (string) Str::uuid7()]],
    'status' => [['status' => 'pending']],
])->with([
    'guest' => false,
    'user' => true,
]);

it('returns 429 after 60 requests in a minute from the same guest', function () {
    Quote::factory()->create();

    for ($request = 1; $request <= 60; $request++) {
        $this->getJson(route('quotes.random'));
    }

    $response = $this->getJson(route('quotes.random'));

    $response->assertTooManyRequests();
});

describe('serves', function () {
    it('records the quote it serves to a guest, without a user', function () {
        $this->freezeSecond();
        $quote = Quote::factory()->published()->create();

        $this->getJson(route('quotes.random'))->assertOk();

        expect(QuoteServe::query()->sole())
            ->quote_id->toBe($quote->id)
            ->user_id->toBeNull()
            ->created_at->toEqual(now());
    });

    it('records the user of the token the request sent', function () {
        $user = User::factory()->create();
        Quote::factory()->published()->create();

        $this->withToken($user->createToken('auth_token')->plainTextToken)->getJson(route('quotes.random'))->assertOk();

        expect(QuoteServe::query()->sole()->user_id)->toBe($user->id);
    });

    it('records every serve, so each quote keeps its count', function () {
        $quote = Quote::factory()->published()->create();

        $this->getJson(route('quotes.random'))->assertOk();
        $this->getJson(route('quotes.random'))->assertOk();

        expect($quote->serves()->count())->toBe(2);
    });

    it('records nothing when no quote is served', function () {
        Quote::factory()->published()->create();
        Quote::query()->update(['status' => 'pending']);

        $this->getJson(route('quotes.random'))->assertNotFound();
        $this->getJson(route('quotes.random', ['filter' => ['category' => (string) Str::uuid7()]]))->assertBadRequest();

        $this->assertDatabaseEmpty('quote_serves');
    });
});
