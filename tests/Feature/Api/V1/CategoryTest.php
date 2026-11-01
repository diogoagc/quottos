<?php

use App\Models\Category;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

describe('index', function () {
    it('filters categories by name case-insensitively without splitting the term on commas', function () {
        Sanctum::actingAs(User::factory()->create());
        $category = Category::factory()->create(['name' => 'Love, Loss']);
        Category::factory()->create(['name' => 'Self-love']);

        $response = $this->getJson(route('categories.index', ['filter' => ['name' => 'LOVE, LOSS']]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $category->id]);
    });

    it('returns only the categories the user created when mine is 1', function () {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $category = Category::factory()->for($user, 'creator')->create();
        Category::factory()->create();

        $response = $this->getJson(route('categories.index', ['filter' => ['mine' => 1]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $category->id]);
    });

    it('returns every category when mine is 0', function () {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        Category::factory()->for($user, 'creator')->create();
        Category::factory()->create();

        $response = $this->getJson(route('categories.index', ['filter' => ['mine' => 0]]));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('returns only validated categories when validated is 1', function () {
        Sanctum::actingAs(User::factory()->create());
        $category = Category::factory()->validated()->create();
        Category::factory()->create();

        $response = $this->getJson(route('categories.index', ['filter' => ['validated' => 1]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $category->id]);
    });

    it('returns only categories that are not validated when validated is 0', function () {
        Sanctum::actingAs(User::factory()->create());
        Category::factory()->validated()->create();
        $category = Category::factory()->create();

        $response = $this->getJson(route('categories.index', ['filter' => ['validated' => 0]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $category->id]);
    });

    it('sorts categories by newest first by default', function () {
        Sanctum::actingAs(User::factory()->create());
        $newer = Category::factory()->create(['created_at' => now()]);
        $older = Category::factory()->create(['created_at' => now()->subDay()]);

        $response = $this->getJson(route('categories.index'));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $newer->id, (string) $older->id]);
    });

    it('sorts categories by name', function () {
        Sanctum::actingAs(User::factory()->create());
        $alpha = Category::factory()->create(['name' => 'Alpha']);
        $beta = Category::factory()->create(['name' => 'Beta']);

        $response = $this->getJson(route('categories.index', ['sort' => 'name']));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $alpha->id, (string) $beta->id]);
    });

    it('eager loads the requested includes instead of querying once per category', function () {
        Sanctum::actingAs(User::factory()->create());
        Category::factory()->count(3)->hasAttached(Quote::factory())->create();
        DB::enableQueryLog();

        $response = $this->getJson(route('categories.index', ['include' => 'quotes,creator']));

        $response->assertOk()->assertJsonCount(3, 'data');
        expect(DB::getQueryLog())->toHaveCount(4);
    });

    it('returns 400 when the query asks for something that is not allowed', function (array $query) {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson(route('categories.index', $query));

        $response->assertBadRequest();
    })->with([
        'unknown filter' => [['filter' => ['slug' => 'love']]],
        'unknown sort' => [['sort' => 'slug']],
        'unknown include' => [['include' => 'validator']],
    ]);

    it('returns 422 when a query value is invalid', function (array $query, string $field, string $message) {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson(route('categories.index', $query));

        $response->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);
    })->with([
        'name longer than 255 characters' => [['filter' => ['name' => str_repeat('a', 256)]], 'filter.name', 'The filter.name field must not be greater than 255 characters.'],
        'mine that is not a boolean' => [['filter' => ['mine' => 'maybe']], 'filter.mine', 'The selected filter.mine is invalid.'],
        'validated that is not a boolean' => [['filter' => ['validated' => 'maybe']], 'filter.validated', 'The selected filter.validated is invalid.'],
        'include that is not a string' => [['include' => ['quotes']], 'include', 'The include field must be a string.'],
    ]);
});
