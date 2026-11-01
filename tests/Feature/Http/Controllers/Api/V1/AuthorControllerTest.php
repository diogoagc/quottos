<?php

use App\Models\Author;
use App\Models\Quote;
use Illuminate\Support\Facades\DB;

describe('index', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->getJson(route('authors.index'));

        $response->assertUnauthorized();
    });

    it('paginates the authors', function () {
        actingAsUser();
        Author::factory()->count(3)->create();

        $response = $this->getJson(route('authors.index', ['per_page' => 2]));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('returns 422 when more than 100 authors per page are requested', function () {
        actingAsUser();

        $response = $this->getJson(route('authors.index', ['per_page' => 101]));

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page' => 'The per page field must not be greater than 100.']);
    });

    it('filters authors by name case-insensitively without splitting the term on commas', function () {
        actingAsUser();
        $author = Author::factory()->create(['name' => 'Martin Luther King, Jr.']);
        Author::factory()->create(['name' => 'Billie Jean King']);

        $response = $this->getJson(route('authors.index', ['filter' => ['name' => 'KING, JR']]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $author->id]);
    });

    it('returns only the authors the user created when mine is 1', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();
        Author::factory()->create();

        $response = $this->getJson(route('authors.index', ['filter' => ['mine' => 1]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $author->id]);
    });

    it('returns every author when mine is 0', function () {
        $user = actingAsUser();
        Author::factory()->for($user, 'creator')->create();
        Author::factory()->create();

        $response = $this->getJson(route('authors.index', ['filter' => ['mine' => 0]]));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('returns only validated authors when validated is 1', function () {
        actingAsUser();
        $author = Author::factory()->validated()->create();
        Author::factory()->create();

        $response = $this->getJson(route('authors.index', ['filter' => ['validated' => 1]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $author->id]);
    });

    it('returns only authors that are not validated when validated is 0', function () {
        actingAsUser();
        Author::factory()->validated()->create();
        $author = Author::factory()->create();

        $response = $this->getJson(route('authors.index', ['filter' => ['validated' => 0]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $author->id]);
    });

    it('sorts authors by newest first by default', function () {
        actingAsUser();
        $newer = Author::factory()->create(['created_at' => now()]);
        $older = Author::factory()->create(['created_at' => now()->subDay()]);

        $response = $this->getJson(route('authors.index'));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $newer->id, (string) $older->id]);
    });

    it('sorts authors by name', function () {
        actingAsUser();
        $alpha = Author::factory()->create(['name' => 'Alpha']);
        $beta = Author::factory()->create(['name' => 'Beta']);

        $response = $this->getJson(route('authors.index', ['sort' => 'name']));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $alpha->id, (string) $beta->id]);
    });

    it('eager loads the requested includes instead of querying once per author', function () {
        actingAsUser();
        Author::factory()->count(3)->has(Quote::factory())->create();
        DB::enableQueryLog();

        $response = $this->getJson(route('authors.index', ['include' => 'quotes,creator']));

        $response->assertOk()->assertJsonCount(3, 'data');
        expect(DB::getQueryLog())->toHaveCount(4);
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
        $author = Author::factory()->create();

        $response = $this->getJson(route('authors.show', $author));

        $response->assertUnauthorized();
    });

    it('returns an author created by another user', function () {
        actingAsUser();
        $author = Author::factory()->create(['name' => 'Albert Einstein']);

        $response = $this->getJson(route('authors.show', $author));

        $response->assertOk()
            ->assertJsonPath('data.id', (string) $author->id)
            ->assertJsonPath('data.attributes', ['name' => 'Albert Einstein', 'slug' => 'albert-einstein']);
    });

    it('returns 404 when the author does not exist', function () {
        actingAsUser();

        $response = $this->getJson(route('authors.show', 999));

        $response->assertNotFound();
    });
});

describe('store', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->postJson(route('authors.store'), ['name' => 'Albert Einstein']);

        $response->assertUnauthorized();
        $this->assertDatabaseEmpty('authors');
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

    it('returns 422 when the name is invalid', function (mixed $name, string $message) {
        actingAsUser();

        $response = $this->postJson(route('authors.store'), ['name' => $name]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['name' => $message]);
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

    it('returns 403 when the user does not own the author', function () {
        actingAsUser();
        $author = Author::factory()->create(['name' => 'Albert Einstein']);

        $response = $this->patchJson(route('authors.update', $author), ['name' => 'Someone Else']);

        $response->assertForbidden();
        expect($author->fresh()->name)->toBe('Albert Einstein');
    });

    it('returns 404 when the author does not exist', function () {
        actingAsUser();

        $response = $this->patchJson(route('authors.update', 999), ['name' => 'Albert Einstein']);

        $response->assertNotFound();
    });

    it('returns 422 when the name is longer than 255 characters', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();

        $response = $this->patchJson(route('authors.update', $author), ['name' => str_repeat('a', 256)]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'The name field must not be greater than 255 characters.']);
    });
});

describe('destroy', function () {
    it('returns 401 when no token is provided', function () {
        $author = Author::factory()->create();

        $response = $this->deleteJson(route('authors.destroy', $author));

        $response->assertUnauthorized();
        $this->assertModelExists($author);
    });

    it('deletes an author the user owns', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();

        $response = $this->deleteJson(route('authors.destroy', $author));

        $response->assertNoContent();
        $this->assertModelMissing($author);
    });

    it('returns 403 when the user does not own the author', function () {
        actingAsUser();
        $author = Author::factory()->create();

        $response = $this->deleteJson(route('authors.destroy', $author));

        $response->assertForbidden();
        $this->assertModelExists($author);
    });

    it('returns 404 when the author does not exist', function () {
        actingAsUser();

        $response = $this->deleteJson(route('authors.destroy', 999));

        $response->assertNotFound();
    });

    it('returns 409 when the author still has quotes', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->has(Quote::factory())->create();

        $response = $this->deleteJson(route('authors.destroy', $author));

        $response->assertConflict()
            ->assertJsonPath('message', 'This author cannot be deleted while it still has quotes.');
        $this->assertModelExists($author);
    });
});
