<?php

use App\Models\Author;
use App\Models\Quote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

describe('index', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->getJson(route('authors.index'));

        $response->assertUnauthorized();
    });

    it('paginates the user\'s authors', function () {
        $user = actingAsUser();
        Author::factory()->count(3)->for($user, 'creator')->create();

        $response = $this->getJson(route('authors.index', ['per_page' => 2]));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('does not list the authors of other users', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();
        Author::factory()->create();

        $response = $this->getJson(route('authors.index'));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $author->id]);
    });

    it('lists every author for an admin', function () {
        actingAsAdmin();
        Author::factory()->count(2)->create();

        $response = $this->getJson(route('authors.index'));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('returns 422 when more than 100 authors per page are requested', function () {
        actingAsUser();

        $response = $this->getJson(route('authors.index', ['per_page' => 101]));

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['per_page' => 'The per page field must not be greater than 100.']);
    });

    it('filters authors by name case-insensitively without splitting the term on commas', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create(['name' => 'Martin Luther King, Jr.']);
        Author::factory()->for($user, 'creator')->create(['name' => 'Billie Jean King']);

        $response = $this->getJson(route('authors.index', ['filter' => ['name' => 'KING, JR']]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $author->id]);
    });

    it('returns only the admin\'s own authors when mine is 1', function () {
        $admin = actingAsAdmin();
        $author = Author::factory()->for($admin, 'creator')->create();
        Author::factory()->create();

        $response = $this->getJson(route('authors.index', ['filter' => ['mine' => 1]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $author->id]);
    });

    it('returns every author to an admin when mine is 0', function () {
        $admin = actingAsAdmin();
        Author::factory()->for($admin, 'creator')->create();
        Author::factory()->create();

        $response = $this->getJson(route('authors.index', ['filter' => ['mine' => 0]]));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('returns only the authors with the requested moderation status', function (string $status) {
        $user = actingAsUser();
        $pending = Author::factory()->for($user, 'creator')->create();
        $approved = Author::factory()->for($user, 'creator')->approved()->create();
        $rejected = Author::factory()->for($user, 'creator')->rejected()->create();

        $response = $this->getJson(route('authors.index', ['filter' => ['status' => $status]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) ${$status}->id]);
    })->with(['pending', 'approved', 'rejected']);

    it('filters visible authors by creator', function (bool $admin) {
        $admin ? actingAsAdmin() : actingAsUser();
        $record = Author::factory()->create();
        Author::factory()->create();

        $response = $this->getJson(route('authors.index', ['filter' => ['creator' => $record->created_by]]));

        $response->assertOk()->assertJsonPath('data.*.id', $admin ? [(string) $record->id] : []);
    })->with([true, false]);

    it('sorts authors by newest first by default', function () {
        $user = actingAsUser();
        $newer = Author::factory()->for($user, 'creator')->create(['created_at' => now()]);
        $older = Author::factory()->for($user, 'creator')->create(['created_at' => now()->subDay()]);

        $response = $this->getJson(route('authors.index'));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $newer->id, (string) $older->id]);
    });

    it('sorts authors by name', function () {
        $user = actingAsUser();
        $alpha = Author::factory()->for($user, 'creator')->create(['name' => 'Alpha']);
        $beta = Author::factory()->for($user, 'creator')->create(['name' => 'Beta']);

        $response = $this->getJson(route('authors.index', ['sort' => 'name']));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $alpha->id, (string) $beta->id]);
    });

    it('eager loads the requested includes instead of querying once per author', function () {
        $user = actingAsUser();
        Author::factory()->count(3)->for($user, 'creator')->has(Quote::factory()->for($user, 'creator'))->create();
        DB::enableQueryLog();

        $response = $this->getJson(route('authors.index', ['include' => 'quotes,creator']));

        $response->assertOk()->assertJsonCount(3, 'data');
        expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_starts_with($query['query'], 'select')))->toHaveCount(4);
    });

    it('returns 400 when the query asks for something that is not allowed', function (array $query) {
        actingAsUser();

        $response = $this->getJson(route('authors.index', $query));

        $response->assertBadRequest();
    })->with([
        'unknown filter' => [['filter' => ['slug' => 'king']]],
        'unknown sort' => [['sort' => 'slug']],
        'unknown include' => [['include' => 'validator']],
    ]);

    it('returns 422 when a query value is invalid', function (array $query, string $field, string $message) {
        actingAsUser();

        $response = $this->getJson(route('authors.index', $query));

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
        $author = Author::factory()->create();

        $response = $this->getJson(route('authors.show', $author));

        $response->assertUnauthorized();
    });

    it('returns an author the user owns', function () {
        $this->travelTo('2026-01-01 10:00:00');
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create(['name' => 'Albert Einstein']);

        $response = $this->getJson(route('authors.show', $author));

        $response->assertOk()
            ->assertJsonPath('data.id', (string) $author->id)
            ->assertJsonPath('data.attributes', [
                'name' => 'Albert Einstein',
                'slug' => 'albert-einstein',
                'status' => 'pending',
                'revision' => 1,
                'rejection_reason' => null,
                'moderated_at' => null,
                'created_at' => '2026-01-01T10:00:00.000000Z',
                'updated_at' => '2026-01-01T10:00:00.000000Z',
            ]);
    });

    it('shows that the author was rejected, and why', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->rejected(reason: 'Misspelled.')->create();

        $response = $this->getJson(route('authors.show', $author));

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'rejected')
            ->assertJsonPath('data.attributes.rejection_reason', 'Misspelled.');
    });

    it('includes the quotes and the creator when they are requested', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();
        $quote = Quote::factory()->for($author)->for($user, 'creator')->create();

        $response = $this->getJson(route('authors.show', [$author, 'include' => 'quotes,creator']));

        $response->assertOk()
            ->assertJsonPath('data.relationships.quotes.data', [['id' => (string) $quote->id, 'type' => 'quotes']])
            ->assertJsonPath('data.relationships.creator.data', ['id' => (string) $user->id, 'type' => 'users'])
            ->assertJsonCount(2, 'included');
    });

    it('returns 404 when the author belongs to another user', function () {
        actingAsUser();
        $author = Author::factory()->create();

        $response = $this->getJson(route('authors.show', $author));

        $response->assertNotFound();
    });

    it('lets an admin view the author of another user', function () {
        actingAsAdmin();
        $author = Author::factory()->create();

        $response = $this->getJson(route('authors.show', $author));

        $response->assertOk()->assertJsonPath('data.id', (string) $author->id);
    });

    it('returns 404 when the author does not exist', function () {
        actingAsUser();

        $response = $this->getJson(route('authors.show', (string) Str::uuid7()));

        $response->assertNotFound();
    });
});

describe('store', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->postJson(route('authors.store'), ['name' => 'Albert Einstein']);

        $response->assertUnauthorized();
        $this->assertDatabaseEmpty('authors');
    });

    it('creates the 1000th record of a user who owns 999 quotes, authors and categories', function () {
        $user = actingAsUser();
        ownContent($user, authors: 249, categories: 150, quotes: 600);

        $response = $this->postJson(route('authors.store'), ['name' => 'Albert Einstein']);

        $response->assertCreated();
        expect($user->ownedContentCount())->toBe(1000);
    });

    it('returns 409 for a 1001st record, and creates nothing', function () {
        $user = actingAsUser();
        ownContent($user, authors: 250, categories: 150, quotes: 600);

        $response = $this->postJson(route('authors.store'), ['name' => 'Albert Einstein']);

        $response->assertConflict()->assertJsonPath(
            'errors.0.detail',
            'An account can own at most 1000 quotes, authors and categories in total. Delete some before creating more.',
        );
        $this->assertDatabaseMissing('authors', ['name' => 'Albert Einstein']);
    });

    it('creates an author owned by the user', function () {
        $user = actingAsUser();

        $response = $this->postJson(route('authors.store'), ['name' => 'Albert Einstein']);

        $response->assertCreated()->assertJsonPath('data.attributes.name', 'Albert Einstein');
        $this->assertDatabaseHas('authors', [
            'name' => 'Albert Einstein',
            'slug' => 'albert-einstein',
            'created_by' => $user->id,
        ]);
    });

    it('returns 422 when the user already has an author with that name, whatever its case', function () {
        $user = actingAsUser();
        Author::factory()->for($user, 'creator')->create(['name' => 'Albert Einstein']);

        $response = $this->postJson(route('authors.store'), ['name' => 'ALBERT einstein']);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['name' => 'The name has already been taken.']);
        $this->assertDatabaseCount('authors', 1);
    });

    it('lets two users have an author with the same name', function () {
        $user = actingAsUser();
        Author::factory()->create(['name' => 'Albert Einstein']);

        $response = $this->postJson(route('authors.store'), ['name' => 'Albert Einstein']);

        $response->assertCreated();
        $this->assertDatabaseHas('authors', [
            'name' => 'Albert Einstein',
            'slug' => 'albert-einstein',
            'created_by' => $user->id,
        ]);
    });

    it('returns 422 when the name is invalid', function (mixed $name, string $message) {
        actingAsUser();

        $response = $this->postJson(route('authors.store'), ['name' => $name]);

        $response->assertUnprocessable()->assertJsonApiValidationErrors(['name' => $message]);
        $this->assertDatabaseEmpty('authors');
    })->with([
        'missing' => [null, 'The name field is required.'],
        'not a string' => [['Albert'], 'The name field must be a string.'],
        'longer than 255 characters' => [str_repeat('a', 256), 'The name field must not be greater than 255 characters.'],
    ]);
});

describe('update', function () {
    it('returns 401 when no token is provided', function () {
        $author = Author::factory()->create();

        $response = $this->patchJson(route('authors.update', $author), ['name' => 'Albert Einstein']);

        $response->assertUnauthorized();
    });

    it('updates an author the user owns', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create(['name' => 'Albert Einstien']);

        $response = $this->patchJson(route('authors.update', $author), ['name' => 'Albert Einstein']);

        $response->assertOk()->assertJsonPath('data.attributes.name', 'Albert Einstein');
        expect($author->fresh()->name)->toBe('Albert Einstein');
    });

    it('sends a renamed author back to pending as a new revision, without its previous decision', function (string $state, array $stateArguments) {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->{$state}(...$stateArguments)->create(['name' => 'Albert Einstien']);

        $response = $this->patchJson(route('authors.update', $author), ['name' => 'Albert Einstein']);

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'pending')
            ->assertJsonPath('data.attributes.revision', 2)
            ->assertJsonPath('data.attributes.rejection_reason', null)
            ->assertJsonPath('data.attributes.moderated_at', null);
        expect($author->fresh())
            ->isPending()->toBeTrue()
            ->moderated_by->toBeNull();
    })->with([
        'approved' => ['approved', []],
        'rejected' => ['rejected', ['reason' => 'Misspelled.']],
    ]);

    it('lets the owner change only the case of the name', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create(['name' => 'albert einstein']);

        $response = $this->patchJson(route('authors.update', $author), ['name' => 'Albert Einstein']);

        $response->assertOk();
        expect($author->fresh()->name)->toBe('Albert Einstein');
    });

    it('returns 422 when the owner already has another author with that name, whatever its case', function () {
        $user = actingAsUser();
        Author::factory()->for($user, 'creator')->create(['name' => 'Albert Einstein']);
        $author = Author::factory()->for($user, 'creator')->create(['name' => 'Isaac Newton']);

        $response = $this->patchJson(route('authors.update', $author), ['name' => 'ALBERT einstein']);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['name' => 'The name has already been taken.']);
        expect($author->fresh()->name)->toBe('Isaac Newton');
    });

    it('returns 404 when the author belongs to another user', function () {
        actingAsUser();
        $author = Author::factory()->create(['name' => 'Albert Einstein']);

        $response = $this->patchJson(route('authors.update', $author), ['name' => 'Someone Else']);

        $response->assertNotFound();
        expect($author->fresh()->name)->toBe('Albert Einstein');
    });

    it('lets an admin rename the author of another user', function () {
        actingAsAdmin();
        $author = Author::factory()->create(['name' => 'Albert Einstien']);

        $response = $this->patchJson(route('authors.update', $author), ['name' => 'Albert Einstein']);

        $response->assertOk();
        expect($author->fresh()->name)->toBe('Albert Einstein');
    });

    it('checks the name against the owner\'s authors when an admin renames it', function () {
        actingAsAdmin();
        $author = Author::factory()->create(['name' => 'Isaac Newton']);
        Author::factory()->for($author->creator, 'creator')->create(['name' => 'Albert Einstein']);

        $response = $this->patchJson(route('authors.update', $author), ['name' => 'Albert Einstein']);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['name' => 'The name has already been taken.']);
    });

    it('returns 404 when the author does not exist', function () {
        actingAsUser();

        $response = $this->patchJson(route('authors.update', (string) Str::uuid7()), ['name' => 'Albert Einstein']);

        $response->assertNotFound();
    });

    it('returns 422 when the name is longer than 255 characters', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();

        $response = $this->patchJson(route('authors.update', $author), ['name' => str_repeat('a', 256)]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['name' => 'The name field must not be greater than 255 characters.']);
    });
});

describe('destroy', function () {
    it('returns 401 when no token is provided', function () {
        $author = Author::factory()->create();

        $response = $this->deleteJson(route('authors.destroy', $author));

        $response->assertUnauthorized();
        $this->assertModelExists($author);
    });

    it('deletes an author the user owns permanently', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();

        $response = $this->deleteJson(route('authors.destroy', $author));

        $response->assertNoContent();
        $this->assertModelMissing($author);
    });

    it('lets an admin delete the author of another user', function () {
        actingAsAdmin();
        $author = Author::factory()->create();

        $response = $this->deleteJson(route('authors.destroy', $author));

        $response->assertNoContent();
        $this->assertModelMissing($author);
    });

    it('returns 404 when the author belongs to another user', function () {
        actingAsUser();
        $author = Author::factory()->create();

        $response = $this->deleteJson(route('authors.destroy', $author));

        $response->assertNotFound();
        $this->assertModelExists($author);
    });

    it('returns 404 when the author does not exist', function () {
        actingAsUser();

        $response = $this->deleteJson(route('authors.destroy', (string) Str::uuid7()));

        $response->assertNotFound();
    });

    it('returns 409 when the author still has quotes', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->has(Quote::factory()->for($user, 'creator'))->create();

        $response = $this->deleteJson(route('authors.destroy', $author));

        $response->assertConflict()
            ->assertJsonPath('errors.0.detail', 'This author cannot be deleted while it still has quotes.');
        $this->assertModelExists($author);
    });
});
