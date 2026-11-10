<?php

use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

describe('index', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->getJson(route('quotes.index'));

        $response->assertUnauthorized();
    });

    it('paginates the quotes', function () {
        actingAsUser();
        Quote::factory()->count(3)->published()->create();

        $response = $this->getJson(route('quotes.index', ['per_page' => 2]));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('lists the user\'s own quotes whatever their status, and only the published quotes of others', function () {
        $user = actingAsUser();
        $ownPending = Quote::factory()->for($user, 'creator')->create(['created_at' => now()->subMinutes(1)]);
        $ownRejected = Quote::factory()->for($user, 'creator')->rejected()->create(['created_at' => now()->subMinutes(2)]);
        $othersPublished = Quote::factory()->published()->create(['created_at' => now()->subMinutes(3)]);
        Quote::factory()->create();
        Quote::factory()->approved()->create();
        Quote::factory()->rejected()->create();

        $response = $this->getJson(route('quotes.index'));

        $response->assertOk()->assertJsonPath('data.*.id', [$ownPending->id, $ownRejected->id, $othersPublished->id]);
    });

    it('hides another user\'s approved quote while its author or one of its categories is not approved', function () {
        actingAsUser();
        Quote::factory()->approved()->create();
        Quote::factory()->published()->hasAttached(Category::factory()->rejected())->create();
        $published = Quote::factory()->published()->hasAttached(Category::factory()->approved())->create();

        $response = $this->getJson(route('quotes.index'));

        $response->assertOk()->assertJsonPath('data.*.id', [$published->id]);
    });

    it('lists every quote for an admin', function () {
        actingAsAdmin();
        Quote::factory()->create();
        Quote::factory()->rejected()->create();
        Quote::factory()->published()->create();

        $response = $this->getJson(route('quotes.index'));

        $response->assertOk()->assertJsonCount(3, 'data');
    });

    it('returns 422 when more than 100 quotes per page are requested', function () {
        actingAsUser();

        $response = $this->getJson(route('quotes.index', ['per_page' => 101]));

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['per_page' => 'The per page field must not be greater than 100.']);
    });

    it('filters quotes by author', function () {
        actingAsUser();
        $author = Author::factory()->approved()->create();
        $quote = Quote::factory()->approved()->for($author)->create(['created_by' => $author->created_by]);
        Quote::factory()->published()->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['author' => $author->id]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $quote->id]);
    });

    it('filters quotes by category', function () {
        actingAsUser();
        $category = Category::factory()->approved()->create();
        $quote = Quote::factory()->published()->hasAttached($category)->create();
        Quote::factory()->published()->hasAttached(Category::factory()->approved())->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['category' => $category->id]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $quote->id]);
    });

    it('filters quotes by creator', function () {
        actingAsUser();
        $creator = User::factory()->create();
        $quote = Quote::factory()->for($creator, 'creator')->published()->create();
        Quote::factory()->published()->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['creator' => $creator->id]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $quote->id]);
    });

    it('only finds the published quotes of another creator', function () {
        actingAsUser();
        $creator = User::factory()->create();
        $published = Quote::factory()->for($creator, 'creator')->published()->create();
        Quote::factory()->for($creator, 'creator')->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['creator' => $creator->id]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $published->id]);
    });

    it('returns only the quotes the user created when mine is 1', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->create();
        Quote::factory()->published()->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['mine' => 1]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $quote->id]);
    });

    it('returns every quote the user may see when mine is 0', function () {
        $user = actingAsUser();
        Quote::factory()->for($user, 'creator')->create();
        Quote::factory()->published()->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['mine' => 0]]));

        $response->assertOk()->assertJsonCount(2, 'data');
    });

    it('returns only the quotes with the requested moderation status', function (string $status) {
        $user = actingAsUser();
        $pending = Quote::factory()->for($user, 'creator')->create();
        $approved = Quote::factory()->for($user, 'creator')->approved()->create();
        $rejected = Quote::factory()->for($user, 'creator')->rejected()->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['status' => $status]]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) ${$status}->id]);
    })->with(['pending', 'approved', 'rejected']);

    it('searches the content case-insensitively without splitting the term on commas', function () {
        actingAsUser();
        $quote = Quote::factory()->published()->create(['content' => 'To be, or not to be.']);
        Quote::factory()->published()->create(['content' => 'Let it be.']);

        $response = $this->getJson(route('quotes.index', ['filter' => ['search' => 'BE, OR']]));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $quote->id]);
    });

    it('sorts quotes by newest first by default', function () {
        actingAsUser();
        $newer = Quote::factory()->published()->create(['created_at' => now()]);
        $older = Quote::factory()->published()->create(['created_at' => now()->subDay()]);

        $response = $this->getJson(route('quotes.index'));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $newer->id, (string) $older->id]);
    });

    it('sorts quotes by content', function () {
        actingAsUser();
        $alpha = Quote::factory()->published()->create(['content' => 'Alpha']);
        $beta = Quote::factory()->published()->create(['content' => 'Beta']);

        $response = $this->getJson(route('quotes.index', ['sort' => 'content']));

        $response->assertOk()->assertJsonPath('data.*.id', [(string) $alpha->id, (string) $beta->id]);
    });

    it('eager loads the requested includes instead of querying once per quote', function () {
        actingAsUser();
        Quote::factory()->count(3)->published()->hasAttached(Category::factory()->approved())->create();
        DB::enableQueryLog();

        $response = $this->getJson(route('quotes.index', ['include' => 'author,categories,creator']));

        $response->assertOk()->assertJsonCount(9, 'included');
        expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_starts_with($query['query'], 'select')))->toHaveCount(5);
    });

    it('applies sparse fieldsets to an included relationship', function () {
        actingAsUser();
        $quote = Quote::factory()->published()->create();

        $response = $this->getJson(route('quotes.index', ['include' => 'author', 'fields' => ['authors' => 'name']]));

        $response->assertOk()->assertJsonPath('included.0.attributes', ['name' => $quote->author->name]);
    });

    it('keeps the query string in the pagination links', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();
        Quote::factory()->count(2)->for($user, 'creator')->for($author)->create();

        $response = $this->getJson(route('quotes.index', ['filter' => ['author' => $author->id], 'per_page' => 1]));

        $response->assertOk();
        expect($response->json('links.next'))->toContain('filter%5Bauthor%5D='.$author->id);
    });

    it('returns 400 when the query asks for something that is not allowed', function (array $query) {
        actingAsUser();

        $response = $this->getJson(route('quotes.index', $query));

        $response->assertBadRequest();
    })->with([
        'unknown filter' => [['filter' => ['content' => 'be']]],
        'unknown sort' => [['sort' => 'author_id']],
        'unknown include' => [['include' => 'validator']],
    ]);

    it('returns 422 when a query value is invalid', function (array $query, string $field, string $message) {
        actingAsUser();

        $response = $this->getJson(route('quotes.index', $query));

        $response->assertUnprocessable()->assertJsonApiValidationErrors([$field => $message]);
    })->with([
        'page below 1' => [['page' => 0], 'page', 'The page field must be at least 1.'],
        'page that is not an integer' => [['page' => 'abc'], 'page', 'The page field must be an integer.'],
        'author that is not a UUID' => [['filter' => ['author' => 'abc']], 'filter.author', 'The filter.author field must be a valid UUID.'],
        'category that is not a UUID' => [['filter' => ['category' => 'abc']], 'filter.category', 'The filter.category field must be a valid UUID.'],
        'creator that is not a UUID' => [['filter' => ['creator' => 'abc']], 'filter.creator', 'The filter.creator field must be a valid UUID.'],
        'mine that is not a boolean' => [['filter' => ['mine' => 'maybe']], 'filter.mine', 'The selected filter.mine is invalid.'],
        'status that is unknown' => [['filter' => ['status' => 'validated']], 'filter.status', 'The selected filter.status is invalid.'],
        'search longer than 255 characters' => [['filter' => ['search' => str_repeat('a', 256)]], 'filter.search', 'The filter.search field must not be greater than 255 characters.'],
        'sort that is not a string' => [['sort' => ['content']], 'sort', 'The sort field must be a string.'],
    ]);
});

describe('show', function () {
    it('returns 401 when no token is provided', function () {
        $quote = Quote::factory()->create();

        $response = $this->getJson(route('quotes.show', $quote));

        $response->assertUnauthorized();
    });

    it('returns a published quote created by another user', function () {
        $this->travelTo('2026-01-01 10:00:00');
        actingAsUser();
        $quote = Quote::factory()->published()->create(['content' => 'To be, or not to be.']);

        $response = $this->getJson(route('quotes.show', $quote));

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
            ]);
    });

    it('shows the user their own rejected quote, and why', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->rejected(reason: 'Misattributed.')->create();

        $response = $this->getJson(route('quotes.show', $quote));

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'rejected')
            ->assertJsonPath('data.attributes.rejection_reason', 'Misattributed.');
    });

    it('returns 404 for another user\'s quote that is not published', function (Quote $quote) {
        actingAsUser();

        $response = $this->getJson(route('quotes.show', $quote));

        $response->assertNotFound();
    })->with([
        'pending' => fn (): Quote => Quote::factory()->create(),
        'rejected' => fn (): Quote => Quote::factory()->rejected()->create(),
        'approved with a pending author' => fn (): Quote => Quote::factory()->approved()->create(),
        'approved with a pending category' => fn (): Quote => Quote::factory()->published()->hasAttached(Category::factory())->create(),
    ]);

    it('lets an admin see a quote that is not published', function () {
        actingAsAdmin();
        $quote = Quote::factory()->rejected()->create();

        $response = $this->getJson(route('quotes.show', $quote));

        $response->assertOk()->assertJsonPath('data.attributes.status', 'rejected');
    });

    it('includes the creator without their email or admin flag for another user', function () {
        $this->travelTo('2026-01-01 10:00:00');
        actingAsUser();
        $creator = User::factory()->create(['name' => 'Jane Doe']);
        $quote = Quote::factory()->for($creator, 'creator')->published()->create();

        $response = $this->getJson(route('quotes.show', [$quote, 'include' => 'creator']));

        $response->assertOk()
            ->assertJsonPath('data.relationships.creator.data', ['id' => (string) $creator->id, 'type' => 'users'])
            ->assertJsonPath('included.0.attributes', [
                'name' => 'Jane Doe',
                'created_at' => '2026-01-01T10:00:00.000000Z',
                'updated_at' => '2026-01-01T10:00:00.000000Z',
            ]);
    });

    it('includes the creator with their email and admin flag for an admin', function () {
        actingAsAdmin();
        $creator = User::factory()->create(['email' => 'jane@example.com']);
        $quote = Quote::factory()->for($creator, 'creator')->create();

        $response = $this->getJson(route('quotes.show', [$quote, 'include' => 'creator']));

        $response->assertOk()
            ->assertJsonPath('included.0.attributes.email', 'jane@example.com')
            ->assertJsonPath('included.0.attributes.is_admin', false);
    });

    it('includes the author when it is requested', function () {
        actingAsUser();
        $quote = Quote::factory()->published()->create();

        $response = $this->getJson(route('quotes.show', [$quote, 'include' => 'author']));

        $response->assertOk()->assertJsonPath('included.0.id', (string) $quote->author_id);
    });

    it('includes one level of relationships only, so a nested include never shows another user\'s rejected quote', function (string $include, string $includedType) {
        $creator = User::factory()->create();
        $author = Author::factory()->for($creator, 'creator')->approved()->create();
        $category = Category::factory()->for($creator, 'creator')->approved()->create();
        $quote = Quote::factory()->for($creator, 'creator')->for($author)->approved()->hasAttached($category)->create();
        Quote::factory()->for($creator, 'creator')->for($author)->rejected(reason: 'Misattributed.')->hasAttached($category)->create();
        actingAsUser();

        $response = $this->getJson(route('quotes.show', [$quote, 'include' => $include]));

        $response->assertOk()
            ->assertJsonCount(1, 'included')
            ->assertJsonPath('included.0.type', $includedType);
    })->with([
        'through the author' => ['author.quotes', 'authors'],
        'through the categories' => ['categories.quotes', 'categories'],
    ]);

    it('returns 404 when the quote does not exist', function () {
        actingAsUser();

        $response = $this->getJson(route('quotes.show', (string) Str::uuid7()));

        $response->assertNotFound();
    });
});

describe('store', function () {
    it('returns 401 when no token is provided', function () {
        $author = Author::factory()->create();

        $response = $this->postJson(route('quotes.store'), ['content' => 'To be.', 'author_id' => $author->id]);

        $response->assertUnauthorized();
        $this->assertDatabaseEmpty('quotes');
    });

    it('creates a quote with its categories, owned by the user', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();
        $category = Category::factory()->for($user, 'creator')->create();

        $response = $this->postJson(route('quotes.store'), [
            'content' => 'To be, or not to be.',
            'author_id' => $author->id,
            'categories' => [$category->id],
        ]);

        $response->assertCreated()->assertJsonPath('data.attributes.content', 'To be, or not to be.');
        $this->assertDatabaseHas('quotes', [
            'content' => 'To be, or not to be.',
            'author_id' => $author->id,
            'created_by' => $user->id,
        ]);
        $this->assertDatabaseHas('category_quote', ['category_id' => $category->id]);
    });

    it('accepts content of up to 1000 characters', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();

        $response = $this->postJson(route('quotes.store'), ['content' => str_repeat('a', 1000), 'author_id' => $author->id]);

        $response->assertCreated();
        expect(Quote::query()->sole()->content)->toHaveLength(1000);
    });

    it('returns 422 when the content is longer than 1000 characters', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();

        $response = $this->postJson(route('quotes.store'), ['content' => str_repeat('a', 1001), 'author_id' => $author->id]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['content' => 'The content field must not be greater than 1000 characters.']);
        $this->assertDatabaseEmpty('quotes');
    });

    it('creates the 1000th record of a user who owns 999 quotes, authors and categories', function () {
        $user = actingAsUser();
        ownContent($user, authors: 250, categories: 150, quotes: 599);

        $response = $this->postJson(route('quotes.store'), [
            'content' => 'To be, or not to be.',
            'author_id' => Author::query()->ownedBy($user)->value('id'),
        ]);

        $response->assertCreated();
        expect($user->ownedContentCount())->toBe(1000);
    });

    it('returns 409 for a 1001st record, and creates nothing', function () {
        $user = actingAsUser();
        ownContent($user, authors: 250, categories: 150, quotes: 600);

        $response = $this->postJson(route('quotes.store'), [
            'content' => 'To be, or not to be.',
            'author_id' => Author::query()->ownedBy($user)->value('id'),
        ]);

        $response->assertConflict()->assertJsonPath(
            'errors.0.detail',
            'An account can own at most 1000 quotes, authors and categories in total. Delete some before creating more.',
        );
        expect($user->ownedContentCount())->toBe(1000);
    });

    it('applies the quota to admins too', function () {
        $admin = actingAsAdmin();
        ownContent($admin, authors: 1, quotes: 999);

        $response = $this->postJson(route('quotes.store'), [
            'content' => 'To be, or not to be.',
            'author_id' => Author::query()->ownedBy($admin)->value('id'),
        ]);

        $response->assertConflict();
    });

    it('returns 422 when the content and author are missing', function () {
        actingAsUser();

        $response = $this->postJson(route('quotes.store'), []);

        $response->assertUnprocessable()->assertJsonApiValidationErrors([
            'content' => 'The content field is required.',
            'author_id' => 'The author id field is required.',
        ]);
    });

    it('returns 422 when the author does not exist', function () {
        actingAsUser();

        $response = $this->postJson(route('quotes.store'), ['content' => 'To be.', 'author_id' => (string) Str::uuid7()]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['author_id' => 'The selected author id is invalid.']);
        $this->assertDatabaseEmpty('quotes');
    });

    it('returns 422 when the author belongs to another user', function () {
        actingAsUser();
        $author = Author::factory()->create();

        $response = $this->postJson(route('quotes.store'), ['content' => 'To be.', 'author_id' => $author->id]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['author_id' => 'The selected author id is invalid.']);
        $this->assertDatabaseEmpty('quotes');
    });

    it('returns 422 when a category does not exist', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();

        $response = $this->postJson(route('quotes.store'), [
            'content' => 'To be.',
            'author_id' => $author->id,
            'categories' => [(string) Str::uuid7()],
        ]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['categories.0' => 'The selected categories.0 is invalid.']);
        $this->assertDatabaseEmpty('quotes');
    });

    it('returns 422 when a category belongs to another user', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();
        $category = Category::factory()->create();

        $response = $this->postJson(route('quotes.store'), [
            'content' => 'To be.',
            'author_id' => $author->id,
            'categories' => [$category->id],
        ]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['categories.0' => 'The selected categories.0 is invalid.']);
        $this->assertDatabaseEmpty('quotes');
    });
});

describe('update', function () {
    it('returns 401 when no token is provided', function () {
        $quote = Quote::factory()->create();

        $response = $this->patchJson(route('quotes.update', $quote), ['content' => 'To be.']);

        $response->assertUnauthorized();
    });

    it('updates a quote the user owns', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->create(['content' => 'To be, or not to bee.']);

        $response = $this->patchJson(route('quotes.update', $quote), ['content' => 'To be, or not to be.']);

        $response->assertOk()->assertJsonPath('data.attributes.content', 'To be, or not to be.');
        expect($quote->fresh()->content)->toBe('To be, or not to be.');
    });

    it('sends an edited quote back to pending as a new revision, without its previous decision', function (string $state, array $stateArguments) {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->{$state}(...$stateArguments)->create(['content' => 'To be, or not to bee.']);

        $response = $this->patchJson(route('quotes.update', $quote), ['content' => 'To be, or not to be.']);

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'pending')
            ->assertJsonPath('data.attributes.revision', 2)
            ->assertJsonPath('data.attributes.rejection_reason', null)
            ->assertJsonPath('data.attributes.moderated_at', null);
        expect($quote->fresh())
            ->isPending()->toBeTrue()
            ->moderated_by->toBeNull();
    })->with([
        'approved' => ['approved', []],
        'rejected' => ['rejected', ['reason' => 'Misattributed.']],
    ]);

    it('sends an approved quote back to pending when its categories change', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->approved()->create();
        $category = Category::factory()->for($user, 'creator')->create();

        $response = $this->patchJson(route('quotes.update', $quote), ['categories' => [$category->id]]);

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'pending')
            ->assertJsonPath('data.attributes.revision', 2);
    });

    it('keeps an approved quote approved when the update changes nothing', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->create();
        $quote = Quote::factory()->for($user, 'creator')->approved()->hasAttached($category)->create(['content' => 'To be.']);

        $response = $this->patchJson(route('quotes.update', $quote), [
            'content' => 'To be.',
            'categories' => [$category->id],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.attributes.status', 'approved')
            ->assertJsonPath('data.attributes.revision', 1);
    });

    it('keeps the categories when they are not sent', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->create();
        $quote = Quote::factory()->for($user, 'creator')->hasAttached($category)->create();

        $response = $this->patchJson(route('quotes.update', $quote), ['content' => 'To be.']);

        $response->assertOk();
        expect($quote->categories()->pluck('categories.id')->all())->toBe([$category->id]);
    });

    it('removes every category when an empty list is sent', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->hasAttached(Category::factory()->for($user, 'creator'))->create();

        $response = $this->patchJson(route('quotes.update', $quote), ['categories' => []]);

        $response->assertOk();
        expect($quote->categories()->exists())->toBeFalse();
    });

    it('replaces the categories with the ones sent', function () {
        $user = actingAsUser();
        $newCategory = Category::factory()->for($user, 'creator')->create();
        $quote = Quote::factory()->for($user, 'creator')->hasAttached(Category::factory()->for($user, 'creator'))->create();

        $response = $this->patchJson(route('quotes.update', $quote), ['categories' => [$newCategory->id]]);

        $response->assertOk();
        expect($quote->categories()->pluck('categories.id')->all())->toBe([$newCategory->id]);
    });

    it('returns 422 when the new author belongs to another user', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->create();
        $author = Author::factory()->create();

        $response = $this->patchJson(route('quotes.update', $quote), ['author_id' => $author->id]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['author_id' => 'The selected author id is invalid.']);
    });

    it('returns 422 when a new category belongs to another user', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->create();
        $category = Category::factory()->create();

        $response = $this->patchJson(route('quotes.update', $quote), ['categories' => [$category->id]]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['categories.0' => 'The selected categories.0 is invalid.']);
    });

    it('lets an admin give a quote another author of the quote\'s owner', function () {
        actingAsAdmin();
        $quote = Quote::factory()->create();
        $ownersAuthor = Author::factory()->for($quote->creator, 'creator')->create();

        $response = $this->patchJson(route('quotes.update', $quote), ['author_id' => $ownersAuthor->id]);

        $response->assertOk();
        expect($quote->fresh()->author_id)->toBe($ownersAuthor->id);
    });

    it('lets an admin change the content and categories of another user\'s quote', function () {
        actingAsAdmin();
        $quote = Quote::factory()->hasAttached(Category::factory())->create(['content' => 'To be, or not to bee.']);
        $ownersCategory = Category::factory()->for($quote->creator, 'creator')->create();

        $response = $this->patchJson(route('quotes.update', $quote), [
            'content' => 'To be, or not to be.',
            'categories' => [$ownersCategory->id],
        ]);

        $response->assertOk()->assertJsonPath('data.attributes.content', 'To be, or not to be.');
        expect($quote->fresh()->content)->toBe('To be, or not to be.');
        expect($quote->categories()->pluck('categories.id')->all())->toBe([$ownersCategory->id]);
    });

    it('returns 422 when an admin gives a quote one of the admin\'s own authors', function () {
        $admin = actingAsAdmin();
        $quote = Quote::factory()->create();
        $adminsAuthor = Author::factory()->for($admin, 'creator')->create();

        $response = $this->patchJson(route('quotes.update', $quote), ['author_id' => $adminsAuthor->id]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['author_id' => 'The selected author id is invalid.']);
    });

    it('returns 403 when the user does not own the published quote', function () {
        actingAsUser();
        $quote = Quote::factory()->published()->create(['content' => 'To be, or not to be.']);

        $response = $this->patchJson(route('quotes.update', $quote), ['content' => 'Something else.']);

        $response->assertForbidden();
        expect($quote->fresh()->content)->toBe('To be, or not to be.');
    });

    it('returns 404 when another user\'s quote is not published', function () {
        actingAsUser();
        $quote = Quote::factory()->create(['content' => 'To be, or not to be.']);

        $response = $this->patchJson(route('quotes.update', $quote), ['content' => 'Something else.']);

        $response->assertNotFound();
        expect($quote->fresh()->content)->toBe('To be, or not to be.');
    });

    it('returns 404 when the quote does not exist', function () {
        actingAsUser();

        $response = $this->patchJson(route('quotes.update', (string) Str::uuid7()), ['content' => 'To be.']);

        $response->assertNotFound();
    });

    it('returns 422 when the author does not exist', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->create();

        $response = $this->patchJson(route('quotes.update', $quote), ['author_id' => (string) Str::uuid7()]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['author_id' => 'The selected author id is invalid.']);
    });

    it('accepts new content of up to 1000 characters', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->create();

        $response = $this->patchJson(route('quotes.update', $quote), ['content' => str_repeat('a', 1000)]);

        $response->assertOk();
        expect($quote->fresh()->content)->toHaveLength(1000);
    });

    it('returns 422 when the new content is longer than 1000 characters', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->create(['content' => 'To be.']);

        $response = $this->patchJson(route('quotes.update', $quote), ['content' => str_repeat('a', 1001)]);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['content' => 'The content field must not be greater than 1000 characters.']);
        expect($quote->fresh()->content)->toBe('To be.');
    });
});

describe('destroy', function () {
    it('returns 401 when no token is provided', function () {
        $quote = Quote::factory()->create();

        $response = $this->deleteJson(route('quotes.destroy', $quote));

        $response->assertUnauthorized();
        $this->assertModelExists($quote);
    });

    it('deletes a quote the user owns permanently', function () {
        $user = actingAsUser();
        $quote = Quote::factory()->for($user, 'creator')->create();

        $response = $this->deleteJson(route('quotes.destroy', $quote));

        $response->assertNoContent();
        $this->assertModelMissing($quote);
    });

    it('lets an admin delete the quote of another user', function () {
        actingAsAdmin();
        $quote = Quote::factory()->create();

        $response = $this->deleteJson(route('quotes.destroy', $quote));

        $response->assertNoContent();
        $this->assertModelMissing($quote);
    });

    it('returns 403 when the user does not own the published quote', function () {
        actingAsUser();
        $quote = Quote::factory()->published()->create();

        $response = $this->deleteJson(route('quotes.destroy', $quote));

        $response->assertForbidden();
        $this->assertModelExists($quote);
    });

    it('returns 404 when another user\'s quote is not published', function () {
        actingAsUser();
        $quote = Quote::factory()->rejected()->create();

        $response = $this->deleteJson(route('quotes.destroy', $quote));

        $response->assertNotFound();
        $this->assertModelExists($quote);
    });

    it('returns 404 when the quote does not exist', function () {
        actingAsUser();

        $response = $this->deleteJson(route('quotes.destroy', (string) Str::uuid7()));

        $response->assertNotFound();
    });
});
