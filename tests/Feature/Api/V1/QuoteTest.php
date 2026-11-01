<?php

use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

describe('index', function () {
    it('filters quotes by author', function () {
        Sanctum::actingAs(User::factory()->create());
        $author = Author::factory()->create();
        $quote = Quote::factory()->for($author)->create();
        Quote::factory()->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['author' => $author->id]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $quote->id]);
    });

    it('filters quotes by category', function () {
        Sanctum::actingAs(User::factory()->create());
        $category = Category::factory()->create();
        $quote = Quote::factory()->hasAttached($category)->create();
        Quote::factory()->hasAttached(Category::factory())->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['category' => $category->id]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $quote->id]);
    });

    it('returns only the quotes the user created when mine is 1', function () {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $quote = Quote::factory()->for($user, 'creator')->create();
        Quote::factory()->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['mine' => 1]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $quote->id]);
    });

    it('returns every quote when mine is 0', function () {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        Quote::factory()->for($user, 'creator')->create();
        Quote::factory()->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['mine' => 0]]));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('returns only validated quotes when validated is 1', function () {
        Sanctum::actingAs(User::factory()->create());
        $quote = Quote::factory()->validated()->create();
        Quote::factory()->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['validated' => 1]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $quote->id]);
    });

    it('returns only quotes that are not validated when validated is 0', function () {
        Sanctum::actingAs(User::factory()->create());
        Quote::factory()->validated()->create();
        $quote = Quote::factory()->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['validated' => 0]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $quote->id]);
    });

    it('searches the content case-insensitively without splitting the term on commas', function () {
        Sanctum::actingAs(User::factory()->create());
        $quote = Quote::factory()->create(['content' => 'To be, or not to be.']);
        Quote::factory()->create(['content' => 'Let it be.']);

        $response = $this->getJson(route('quotes.index', ['filter' => ['search' => 'BE, OR']]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $quote->id]);
    });

    it('sorts quotes by newest first by default', function () {
        Sanctum::actingAs(User::factory()->create());
        $newer = Quote::factory()->create(['created_at' => now()]);
        $older = Quote::factory()->create(['created_at' => now()->subDay()]);

        $response = $this->getJson(route('quotes.index'));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $newer->id, (string) $older->id]);
    });

    it('sorts quotes by content', function () {
        Sanctum::actingAs(User::factory()->create());
        $alpha = Quote::factory()->create(['content' => 'Alpha']);
        $beta = Quote::factory()->create(['content' => 'Beta']);

        $response = $this->getJson(route('quotes.index', ['sort' => 'content']));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $alpha->id, (string) $beta->id]);
    });

    it('eager loads the requested includes instead of querying once per quote', function () {
        Sanctum::actingAs(User::factory()->create());
        Quote::factory()->count(3)->hasAttached(Category::factory())->create();
        DB::enableQueryLog();

        $response = $this->getJson(route('quotes.index', ['include' => 'author,categories,creator']));

        $response->assertOk()->assertJsonCount(6, 'included');
        expect(DB::getQueryLog())->toHaveCount(5);
    });

    it('applies sparse fieldsets to an included relationship', function () {
        Sanctum::actingAs(User::factory()->create());
        $author = Author::factory()->create();
        Quote::factory()->for($author)->create();

        $response = $this->getJson(route('quotes.index', ['include' => 'author', 'fields' => ['authors' => 'name']]));

        $response->assertOk()->assertJsonPath('included.0.attributes', ['name' => $author->name]);
    });

    it('keeps the query string in the pagination links', function () {
        Sanctum::actingAs(User::factory()->create());
        $author = Author::factory()->create();
        Quote::factory()->count(2)->for($author)->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['author' => $author->id], 'per_page' => 1]));

        $response->assertOk();
        expect($response->json('links.next'))->toContain('filter%5Bauthor%5D='.$author->id);
    });

    it('returns 400 when the query asks for something that is not allowed', function (array $query) {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson(route('quotes.index', $query));

        $response->assertBadRequest();
    })->with([
        'unknown filter' => [['filter' => ['content' => 'be']]],
        'unknown sort' => [['sort' => 'author_id']],
        'unknown include' => [['include' => 'validator']],
    ]);

    it('returns 422 when a query value is invalid', function (array $query, string $field, string $message) {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson(route('quotes.index', $query));

        $response->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);
    })->with([
        'author that is not an integer' => [['filter' => ['author' => 'abc']], 'filter.author', 'The filter.author field must be an integer.'],
        'category that is not an integer' => [['filter' => ['category' => 'abc']], 'filter.category', 'The filter.category field must be an integer.'],
        'mine that is not a boolean' => [['filter' => ['mine' => 'maybe']], 'filter.mine', 'The selected filter.mine is invalid.'],
        'validated that is not a boolean' => [['filter' => ['validated' => 'maybe']], 'filter.validated', 'The selected filter.validated is invalid.'],
        'search longer than 255 characters' => [['filter' => ['search' => str_repeat('a', 256)]], 'filter.search', 'The filter.search field must not be greater than 255 characters.'],
        'sort that is not a string' => [['sort' => ['content']], 'sort', 'The sort field must be a string.'],
    ]);
});
