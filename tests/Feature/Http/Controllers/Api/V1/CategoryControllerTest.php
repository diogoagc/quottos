<?php

use App\Models\Category;
use App\Models\Quote;
use Illuminate\Support\Facades\DB;

describe('index', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->getJson(route('categories.index'));

        $response->assertUnauthorized();
    });

    it('paginates the categories', function () {
        actingAsUser();
        Category::factory()->count(3)->create();

        $response = $this->getJson(route('categories.index', ['per_page' => 2]));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('returns 422 when more than 100 categories per page are requested', function () {
        actingAsUser();

        $response = $this->getJson(route('categories.index', ['per_page' => 101]));

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page' => 'The per page field must not be greater than 100.']);
    });

    it('filters categories by name case-insensitively without splitting the term on commas', function () {
        actingAsUser();
        $category = Category::factory()->create(['name' => 'Love, Loss']);
        Category::factory()->create(['name' => 'Self-love']);

        $response = $this->getJson(route('categories.index', ['filter' => ['name' => 'LOVE, LOSS']]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $category->id]);
    });

    it('returns only the categories the user created when mine is 1', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->create();
        Category::factory()->create();

        $response = $this->getJson(route('categories.index', ['filter' => ['mine' => 1]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $category->id]);
    });

    it('returns every category when mine is 0', function () {
        $user = actingAsUser();
        Category::factory()->for($user, 'creator')->create();
        Category::factory()->create();

        $response = $this->getJson(route('categories.index', ['filter' => ['mine' => 0]]));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('returns only validated categories when validated is 1', function () {
        actingAsUser();
        $category = Category::factory()->validated()->create();
        Category::factory()->create();

        $response = $this->getJson(route('categories.index', ['filter' => ['validated' => 1]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $category->id]);
    });

    it('returns only categories that are not validated when validated is 0', function () {
        actingAsUser();
        Category::factory()->validated()->create();
        $category = Category::factory()->create();

        $response = $this->getJson(route('categories.index', ['filter' => ['validated' => 0]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $category->id]);
    });

    it('sorts categories by newest first by default', function () {
        actingAsUser();
        $newer = Category::factory()->create(['created_at' => now()]);
        $older = Category::factory()->create(['created_at' => now()->subDay()]);

        $response = $this->getJson(route('categories.index'));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $newer->id, (string) $older->id]);
    });

    it('sorts categories by name', function () {
        actingAsUser();
        $alpha = Category::factory()->create(['name' => 'Alpha']);
        $beta = Category::factory()->create(['name' => 'Beta']);

        $response = $this->getJson(route('categories.index', ['sort' => 'name']));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $alpha->id, (string) $beta->id]);
    });

    it('eager loads the requested includes instead of querying once per category', function () {
        actingAsUser();
        Category::factory()->count(3)->hasAttached(Quote::factory())->create();
        DB::enableQueryLog();

        $response = $this->getJson(route('categories.index', ['include' => 'quotes,creator']));

        $response->assertOk()->assertJsonCount(3, 'data');
        expect(DB::getQueryLog())->toHaveCount(4);
    });

    it('returns 400 when the query asks for something that is not allowed', function (array $query) {
        actingAsUser();

        $response = $this->getJson(route('categories.index', $query));

        $response->assertBadRequest();
    })->with([
        'unknown filter' => [['filter' => ['slug' => 'love']]],
        'unknown sort' => [['sort' => 'slug']],
        'unknown include' => [['include' => 'validator']],
    ]);

    it('returns 422 when a query value is invalid', function (array $query, string $field, string $message) {
        actingAsUser();

        $response = $this->getJson(route('categories.index', $query));

        $response->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);
    })->with([
        'name longer than 255 characters' => [['filter' => ['name' => str_repeat('a', 256)]], 'filter.name', 'The filter.name field must not be greater than 255 characters.'],
        'mine that is not a boolean' => [['filter' => ['mine' => 'maybe']], 'filter.mine', 'The selected filter.mine is invalid.'],
        'validated that is not a boolean' => [['filter' => ['validated' => 'maybe']], 'filter.validated', 'The selected filter.validated is invalid.'],
        'include that is not a string' => [['include' => ['quotes']], 'include', 'The include field must be a string.'],
    ]);
});

describe('show', function () {
    it('returns 401 when no token is provided', function () {
        $category = Category::factory()->create();

        $response = $this->getJson(route('categories.show', $category));

        $response->assertUnauthorized();
    });

    it('returns a category created by another user', function () {
        actingAsUser();
        $category = Category::factory()->create(['name' => 'Science Fiction']);

        $response = $this->getJson(route('categories.show', $category));

        $response->assertOk()
            ->assertJsonPath('data.id', (string) $category->id)
            ->assertJsonPath('data.attributes', ['name' => 'Science Fiction', 'slug' => 'science-fiction']);
    });

    it('returns 404 when the category does not exist', function () {
        actingAsUser();

        $response = $this->getJson(route('categories.show', 999));

        $response->assertNotFound();
    });
});

describe('store', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->postJson(route('categories.store'), ['name' => 'Science Fiction']);

        $response->assertUnauthorized();
        $this->assertDatabaseEmpty('categories');
    });

    it('creates a category owned by the user', function () {
        $user = actingAsUser();

        $response = $this->postJson(route('categories.store'), ['name' => 'Science Fiction']);

        $response->assertCreated()->assertJsonPath('data.attributes.name', 'Science Fiction');
        $this->assertDatabaseHas('categories', [
            'name' => 'Science Fiction',
            'slug' => 'science-fiction',
            'created_by' => $user->id,
        ]);
    });

    it('returns 422 when the name is invalid', function (mixed $name, string $message) {
        actingAsUser();

        $response = $this->postJson(route('categories.store'), ['name' => $name]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['name' => $message]);
        $this->assertDatabaseEmpty('categories');
    })->with([
        'missing' => [null, 'The name field is required.'],
        'not a string' => [['Science'], 'The name field must be a string.'],
        'longer than 255 characters' => [str_repeat('a', 256), 'The name field must not be greater than 255 characters.'],
    ]);
});

describe('update', function () {
    it('returns 401 when no token is provided', function () {
        $category = Category::factory()->create();

        $response = $this->patchJson(route('categories.update', $category), ['name' => 'Science Fiction']);

        $response->assertUnauthorized();
    });

    it('updates a category the user owns', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->create(['name' => 'Sience Fiction']);

        $response = $this->patchJson(route('categories.update', $category), ['name' => 'Science Fiction']);

        $response->assertOk()->assertJsonPath('data.attributes.name', 'Science Fiction');
        expect($category->fresh()->name)->toBe('Science Fiction');
    });

    it('returns 403 when the user does not own the category', function () {
        actingAsUser();
        $category = Category::factory()->create(['name' => 'Science Fiction']);

        $response = $this->patchJson(route('categories.update', $category), ['name' => 'Fantasy']);

        $response->assertForbidden();
        expect($category->fresh()->name)->toBe('Science Fiction');
    });

    it('returns 404 when the category does not exist', function () {
        actingAsUser();

        $response = $this->patchJson(route('categories.update', 999), ['name' => 'Science Fiction']);

        $response->assertNotFound();
    });

    it('returns 422 when the name is longer than 255 characters', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->create();

        $response = $this->patchJson(route('categories.update', $category), ['name' => str_repeat('a', 256)]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'The name field must not be greater than 255 characters.']);
    });
});

describe('destroy', function () {
    it('returns 401 when no token is provided', function () {
        $category = Category::factory()->create();

        $response = $this->deleteJson(route('categories.destroy', $category));

        $response->assertUnauthorized();
        $this->assertModelExists($category);
    });

    it('deletes a category the user owns', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->create();

        $response = $this->deleteJson(route('categories.destroy', $category));

        $response->assertNoContent();
        $this->assertModelMissing($category);
    });

    it('returns 403 when the user does not own the category', function () {
        actingAsUser();
        $category = Category::factory()->create();

        $response = $this->deleteJson(route('categories.destroy', $category));

        $response->assertForbidden();
        $this->assertModelExists($category);
    });

    it('returns 404 when the category does not exist', function () {
        actingAsUser();

        $response = $this->deleteJson(route('categories.destroy', 999));

        $response->assertNotFound();
    });

    it('returns 409 when the category still has quotes', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->hasAttached(Quote::factory())->create();

        $response = $this->deleteJson(route('categories.destroy', $category));

        $response->assertConflict()
            ->assertJsonPath('message', 'This category cannot be deleted while it still has quotes.');
        $this->assertModelExists($category);
    });
});
