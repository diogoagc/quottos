<?php

use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use App\Models\User;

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

it('returns a quote from the requested category', function () {
    $category = Category::factory()->approved()->create();
    $quote = Quote::factory()->published()->hasAttached($category)->create();
    Quote::factory()->published()->hasAttached(Category::factory()->approved())->create();

    $response = $this->getJson(route('quotes.random', ['filter' => ['category' => $category->id]]));

    $response->assertOk()->assertJsonPath('data.id', (string) $quote->id);
});

it('returns 404 when there are no quotes', function () {
    $response = $this->getJson(route('quotes.random'));

    $response->assertNotFound();
});

it('returns 404 when no quote is in the requested category', function () {
    $emptyCategory = Category::factory()->create();
    Quote::factory()->hasAttached(Category::factory())->create();

    $response = $this->getJson(route('quotes.random', ['filter' => ['category' => $emptyCategory->id]]));

    $response->assertNotFound();
});

it('returns 422 when the category is not a UUID', function () {
    $response = $this->getJson(route('quotes.random', ['filter' => ['category' => 'abc']]));

    $response->assertUnprocessable()
        ->assertJsonApiValidationErrors(['filter.category' => 'The filter.category field must be a valid UUID.']);
});

it('returns 400 when the query asks for a filter that is not allowed', function () {
    $author = Author::factory()->create();

    $response = $this->getJson(route('quotes.random', ['filter' => ['author' => $author->id]]));

    $response->assertBadRequest();
});

it('returns 429 after 60 requests in a minute from the same guest', function () {
    Quote::factory()->create();

    for ($request = 1; $request <= 60; $request++) {
        $this->getJson(route('quotes.random'));
    }

    $response = $this->getJson(route('quotes.random'));

    $response->assertTooManyRequests();
});
