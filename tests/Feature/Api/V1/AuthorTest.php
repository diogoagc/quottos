<?php

use App\Models\Author;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

describe('index', function () {
    it('filters authors by name case-insensitively without splitting the term on commas', function () {
        Sanctum::actingAs(User::factory()->create());
        $author = Author::factory()->create(['name' => 'Martin Luther King, Jr.']);
        Author::factory()->create(['name' => 'Billie Jean King']);

        $response = $this->getJson(route('authors.index', ['filter' => ['name' => 'KING, JR']]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $author->id]);
    });

    it('returns only the authors the user created when mine is 1', function () {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $author = Author::factory()->for($user, 'creator')->create();
        Author::factory()->create();

        $response = $this->getJson(route('authors.index', ['filter' => ['mine' => 1]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $author->id]);
    });

    it('returns every author when mine is 0', function () {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        Author::factory()->for($user, 'creator')->create();
        Author::factory()->create();

        $response = $this->getJson(route('authors.index', ['filter' => ['mine' => 0]]));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('returns only validated authors when validated is 1', function () {
        Sanctum::actingAs(User::factory()->create());
        $author = Author::factory()->validated()->create();
        Author::factory()->create();

        $response = $this->getJson(route('authors.index', ['filter' => ['validated' => 1]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $author->id]);
    });

    it('returns only authors that are not validated when validated is 0', function () {
        Sanctum::actingAs(User::factory()->create());
        Author::factory()->validated()->create();
        $author = Author::factory()->create();

        $response = $this->getJson(route('authors.index', ['filter' => ['validated' => 0]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $author->id]);
    });

    it('sorts authors by newest first by default', function () {
        Sanctum::actingAs(User::factory()->create());
        $newer = Author::factory()->create(['created_at' => now()]);
        $older = Author::factory()->create(['created_at' => now()->subDay()]);

        $response = $this->getJson(route('authors.index'));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $newer->id, (string) $older->id]);
    });

    it('sorts authors by name', function () {
        Sanctum::actingAs(User::factory()->create());
        $alpha = Author::factory()->create(['name' => 'Alpha']);
        $beta = Author::factory()->create(['name' => 'Beta']);

        $response = $this->getJson(route('authors.index', ['sort' => 'name']));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $alpha->id, (string) $beta->id]);
    });

    it('eager loads the requested includes instead of querying once per author', function () {
        Sanctum::actingAs(User::factory()->create());
        Author::factory()->count(3)->has(Quote::factory())->create();
        DB::enableQueryLog();

        $response = $this->getJson(route('authors.index', ['include' => 'quotes,creator']));

        $response->assertOk()->assertJsonCount(3, 'data');
        expect(DB::getQueryLog())->toHaveCount(4);
    });

    it('returns 400 when the query asks for something that is not allowed', function (array $query) {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson(route('authors.index', $query));

        $response->assertBadRequest();
    })->with([
        'unknown filter' => [['filter' => ['slug' => 'king']]],
        'unknown sort' => [['sort' => 'slug']],
        'unknown include' => [['include' => 'validator']],
    ]);

    it('returns 422 when a query value is invalid', function (array $query, string $field, string $message) {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson(route('authors.index', $query));

        $response->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);
    })->with([
        'name longer than 255 characters' => [['filter' => ['name' => str_repeat('a', 256)]], 'filter.name', 'The filter.name field must not be greater than 255 characters.'],
        'mine that is not a boolean' => [['filter' => ['mine' => 'maybe']], 'filter.mine', 'The selected filter.mine is invalid.'],
        'validated that is not a boolean' => [['filter' => ['validated' => 'maybe']], 'filter.validated', 'The selected filter.validated is invalid.'],
        'include that is not a string' => [['include' => ['quotes']], 'include', 'The include field must be a string.'],
    ]);
});
