<?php

use App\Models\Category;
use App\Models\Quote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

describe('index', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->getJson(route('categories.index'));

        $response->assertUnauthorized();
    });

    it('paginates the user\'s categories', function () {
        $user = actingAsUser();
        Category::factory()->count(3)->for($user, 'creator')->create();

        $response = $this->getJson(route('categories.index', ['per_page' => 2]));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('does not list the categories of other users', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->create();
        Category::factory()->create();

        $response = $this->getJson(route('categories.index'));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $category->id]);
    });

    it('lists every category for an admin', function () {
        actingAsAdmin();
        Category::factory()->count(2)->create();

        $response = $this->getJson(route('categories.index'));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('returns 422 when more than 100 categories per page are requested', function () {
        actingAsUser();

        $response = $this->getJson(route('categories.index', ['per_page' => 101]));

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['per_page' => 'The per page field must not be greater than 100.']);
    });

    it('filters categories by name case-insensitively without splitting the term on commas', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->create(['name' => 'Love, Loss']);
        Category::factory()->for($user, 'creator')->create(['name' => 'Self-love']);

        $response = $this->getJson(route('categories.index', ['filter' => ['name' => 'LOVE, LOSS']]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $category->id]);
    });

    it('returns only the admin\'s own categories when mine is 1', function () {
        $admin = actingAsAdmin();
        $category = Category::factory()->for($admin, 'creator')->create();
        Category::factory()->create();

        $response = $this->getJson(route('categories.index', ['filter' => ['mine' => 1]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $category->id]);
    });

    it('returns every category to an admin when mine is 0', function () {
        $admin = actingAsAdmin();
        Category::factory()->for($admin, 'creator')->create();
        Category::factory()->create();

        $response = $this->getJson(route('categories.index', ['filter' => ['mine' => 0]]));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('returns only the categories with the requested moderation status', function (string $status) {
        $user = actingAsUser();
        $pending = Category::factory()->for($user, 'creator')->create();
        $approved = Category::factory()->for($user, 'creator')->approved()->create();
        $rejected = Category::factory()->for($user, 'creator')->rejected()->create();

        $response = $this->getJson(route('categories.index', ['filter' => ['status' => $status]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) ${$status}->id]);
    })->with(['pending', 'approved', 'rejected']);

    it('filters visible categories by creator', function (bool $admin) {
        $admin ? actingAsAdmin() : actingAsUser();
        $record = Category::factory()->create();
        Category::factory()->create();

        $response = $this->getJson(route('categories.index', ['filter' => ['creator' => $record->created_by]]));

        $response->assertOk()->assertJsonPath('data.*.id', $admin ? [(string) $record->id] : []);
    })->with([true, false]);

    it('sorts categories by newest first by default', function () {
        $user = actingAsUser();
        $newer = Category::factory()->for($user, 'creator')->create(['created_at' => now()]);
        $older = Category::factory()->for($user, 'creator')->create(['created_at' => now()->subDay()]);

        $response = $this->getJson(route('categories.index'));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $newer->id, (string) $older->id]);
    });

    it('sorts categories by name', function () {
        $user = actingAsUser();
        $alpha = Category::factory()->for($user, 'creator')->create(['name' => 'Alpha']);
        $beta = Category::factory()->for($user, 'creator')->create(['name' => 'Beta']);

        $response = $this->getJson(route('categories.index', ['sort' => 'name']));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $alpha->id, (string) $beta->id]);
    });

    it('eager loads the requested includes instead of querying once per category', function () {
        $user = actingAsUser();
        Category::factory()->count(3)->for($user, 'creator')->hasAttached(Quote::factory()->for($user, 'creator'))->create();
        DB::enableQueryLog();

        $response = $this->getJson(route('categories.index', ['include' => 'quotes,creator']));

        $response->assertOk()->assertJsonCount(3, 'data');
        expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_starts_with($query['query'], 'select')))->toHaveCount(4);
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

        $response->assertUnprocessable()->assertJsonApiValidationErrors([$field => $message]);
    })->with([
        'page below 1' => [['page' => 0], 'page', 'The page field must be at least 1.'],
        'page that is not an integer' => [['page' => 'abc'], 'page', 'The page field must be an integer.'],
        'name longer than 255 characters' => [['filter' => ['name' => str_repeat('a', 256)]], 'filter.name', 'The filter.name field must not be greater than 255 characters.'],
        'mine that is not a boolean' => [['filter' => ['mine' => 'maybe']], 'filter.mine', 'The selected filter.mine is invalid.'],
        'status that is unknown' => [['filter' => ['status' => 'validated']], 'filter.status', 'The selected filter.status is invalid.'],
        'include that is not a string' => [['include' => ['quotes']], 'include', 'The include field must be a string.'],
    ]);
});

describe('show', function () {
    it('returns 401 when no token is provided', function () {
        $category = Category::factory()->create();

        $response = $this->getJson(route('categories.show', $category));

        $response->assertUnauthorized();
    });

    it('returns a category the user owns', function () {
        $this->travelTo('2026-01-01 10:00:00');
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->create(['name' => 'Science Fiction']);

        $response = $this->getJson(route('categories.show', $category));

        $response->assertOk()
            ->assertJsonPath('data.id', (string) $category->id)
            ->assertJsonPath('data.attributes', [
                'name' => 'Science Fiction',
                'slug' => 'science-fiction',
                'status' => 'pending',
                'revision' => 1,
                'rejection_reason' => null,
                'moderated_at' => null,
                'created_at' => '2026-01-01T10:00:00.000000Z',
                'updated_at' => '2026-01-01T10:00:00.000000Z',
            ]);
    });

    it('shows that the category was rejected, and why', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->rejected(reason: 'Misspelled.')->create();

        $response = $this->getJson(route('categories.show', $category));

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'rejected')
            ->assertJsonPath('data.attributes.rejection_reason', 'Misspelled.');
    });

    it('includes the quotes and the creator when they are requested', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->create();
        $category = Category::factory()->for($user, 'creator')->hasAttached($quote)->create();

        $response = $this->getJson(route('categories.show', [$category, 'include' => 'quotes,creator']));

        $response->assertOk()
            ->assertJsonPath('data.relationships.quotes.data', [['id' => (string) $quote->id, 'type' => 'quotes']])
            ->assertJsonPath('data.relationships.creator.data', ['id' => (string) $user->id, 'type' => 'users'])
            ->assertJsonCount(2, 'included');
    });

    it('returns 404 when the category belongs to another user', function () {
        actingAsUser();
        $category = Category::factory()->create();

        $response = $this->getJson(route('categories.show', $category));

        $response->assertNotFound();
    });

    it('lets an admin view the category of another user', function () {
        actingAsAdmin();
        $category = Category::factory()->create();

        $response = $this->getJson(route('categories.show', $category));

        $response->assertOk()->assertJsonPath('data.id', (string) $category->id);
    });

    it('returns 404 when the category does not exist', function () {
        actingAsUser();

        $response = $this->getJson(route('categories.show', (string) Str::uuid7()));

        $response->assertNotFound();
    });
});

describe('store', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->postJson(route('categories.store'), ['name' => 'Science Fiction']);

        $response->assertUnauthorized();
        $this->assertDatabaseEmpty('categories');
    });

    it('creates the 1000th record of a user who owns 999 quotes, authors and categories', function () {
        $user = actingAsUser();
        ownContent($user, authors: 250, categories: 149, quotes: 600);

        $response = $this->postJson(route('categories.store'), ['name' => 'Science Fiction']);

        $response->assertCreated();
        expect($user->ownedContentCount())->toBe(1000);
    });

    it('returns 409 for a 1001st record, and creates nothing', function () {
        $user = actingAsUser();
        ownContent($user, authors: 250, categories: 150, quotes: 600);

        $response = $this->postJson(route('categories.store'), ['name' => 'Science Fiction']);

        $response->assertConflict()->assertJsonPath(
            'errors.0.detail',
            'An account can own at most 1000 quotes, authors and categories in total. Delete some before creating more.',
        );
        $this->assertDatabaseMissing('categories', ['name' => 'Science Fiction']);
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

    it('returns 422 when the user already has a category with that name, whatever its case', function () {
        $user = actingAsUser();
        Category::factory()->for($user, 'creator')->create(['name' => 'Science Fiction']);

        $response = $this->postJson(route('categories.store'), ['name' => 'SCIENCE fiction']);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['name' => 'The name has already been taken.']);
        $this->assertDatabaseCount('categories', 1);
    });

    it('lets two users have a category with the same name', function () {
        $user = actingAsUser();
        Category::factory()->create(['name' => 'Science Fiction']);

        $response = $this->postJson(route('categories.store'), ['name' => 'Science Fiction']);

        $response->assertCreated();
        $this->assertDatabaseHas('categories', [
            'name' => 'Science Fiction',
            'slug' => 'science-fiction',
            'created_by' => $user->id,
        ]);
    });

    it('returns 422 when the name is invalid', function (mixed $name, string $message) {
        actingAsUser();

        $response = $this->postJson(route('categories.store'), ['name' => $name]);

        $response->assertUnprocessable()->assertJsonApiValidationErrors(['name' => $message]);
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

    it('sends a renamed category back to pending as a new revision, without its previous decision', function (string $state, array $stateArguments) {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->{$state}(...$stateArguments)->create(['name' => 'Sience Fiction']);

        $response = $this->patchJson(route('categories.update', $category), ['name' => 'Science Fiction']);

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'pending')
            ->assertJsonPath('data.attributes.revision', 2)
            ->assertJsonPath('data.attributes.rejection_reason', null)
            ->assertJsonPath('data.attributes.moderated_at', null);
        expect($category->fresh())
            ->isPending()->toBeTrue()
            ->moderated_by->toBeNull();
    })->with([
        'approved' => ['approved', []],
        'rejected' => ['rejected', ['reason' => 'Misspelled.']],
    ]);

    it('lets the owner change only the case of the name', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->create(['name' => 'science fiction']);

        $response = $this->patchJson(route('categories.update', $category), ['name' => 'Science Fiction']);

        $response->assertOk();
        expect($category->fresh()->name)->toBe('Science Fiction');
    });

    it('returns 422 when the owner already has another category with that name, whatever its case', function () {
        $user = actingAsUser();
        Category::factory()->for($user, 'creator')->create(['name' => 'Science Fiction']);
        $category = Category::factory()->for($user, 'creator')->create(['name' => 'Fantasy']);

        $response = $this->patchJson(route('categories.update', $category), ['name' => 'SCIENCE fiction']);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['name' => 'The name has already been taken.']);
        expect($category->fresh()->name)->toBe('Fantasy');
    });

    it('returns 404 when the category belongs to another user', function () {
        actingAsUser();
        $category = Category::factory()->create(['name' => 'Science Fiction']);

        $response = $this->patchJson(route('categories.update', $category), ['name' => 'Fantasy']);

        $response->assertNotFound();
        expect($category->fresh()->name)->toBe('Science Fiction');
    });

    it('lets an admin rename the category of another user', function () {
        actingAsAdmin();
        $category = Category::factory()->create(['name' => 'Sience Fiction']);

        $response = $this->patchJson(route('categories.update', $category), ['name' => 'Science Fiction']);

        $response->assertOk();
        expect($category->fresh()->name)->toBe('Science Fiction');
    });

    it('checks the name against the owner\'s categories when an admin renames it', function () {
        actingAsAdmin();
        $category = Category::factory()->create(['name' => 'Fantasy']);
        Category::factory()->for($category->creator, 'creator')->create(['name' => 'Science Fiction']);

        $response = $this->patchJson(route('categories.update', $category), ['name' => 'Science Fiction']);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['name' => 'The name has already been taken.']);
    });

    it('returns 404 when the category does not exist', function () {
        actingAsUser();

        $response = $this->patchJson(route('categories.update', (string) Str::uuid7()), ['name' => 'Science Fiction']);

        $response->assertNotFound();
    });

    it('returns 422 when the name is longer than 255 characters', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->create();

        $response = $this->patchJson(route('categories.update', $category), ['name' => str_repeat('a', 256)]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['name' => 'The name field must not be greater than 255 characters.']);
    });
});

describe('destroy', function () {
    it('returns 401 when no token is provided', function () {
        $category = Category::factory()->create();

        $response = $this->deleteJson(route('categories.destroy', $category));

        $response->assertUnauthorized();
        $this->assertModelExists($category);
    });

    it('deletes a category the user owns permanently', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->create();

        $response = $this->deleteJson(route('categories.destroy', $category));

        $response->assertNoContent();
        $this->assertModelMissing($category);
    });

    it('lets an admin delete the category of another user', function () {
        actingAsAdmin();
        $category = Category::factory()->create();

        $response = $this->deleteJson(route('categories.destroy', $category));

        $response->assertNoContent();
        $this->assertModelMissing($category);
    });

    it('returns 404 when the category belongs to another user', function () {
        actingAsUser();
        $category = Category::factory()->create();

        $response = $this->deleteJson(route('categories.destroy', $category));

        $response->assertNotFound();
        $this->assertModelExists($category);
    });

    it('returns 404 when the category does not exist', function () {
        actingAsUser();

        $response = $this->deleteJson(route('categories.destroy', (string) Str::uuid7()));

        $response->assertNotFound();
    });

    it('returns 409 when the category still has quotes', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->hasAttached(Quote::factory()->for($user, 'creator'))->create();

        $response = $this->deleteJson(route('categories.destroy', $category));

        $response->assertConflict()
            ->assertJsonPath('errors.0.detail', 'This category cannot be deleted while it still has quotes.');
        $this->assertModelExists($category);
    });
});
