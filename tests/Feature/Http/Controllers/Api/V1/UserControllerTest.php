<?php

use App\Models\Author;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Str;

describe('index', function () {
    it('returns 401 when no token is provided', function () {
        $response = $this->getJson(route('users.index'));

        $response->assertUnauthorized();
    });

    it('returns 403 when a regular user lists the users', function () {
        actingAsUser();

        $response = $this->getJson(route('users.index'));

        $response->assertForbidden();
    });

    it('paginates every user for an admin', function () {
        actingAsAdmin();
        User::factory()->count(2)->create();

        $response = $this->getJson(route('users.index', ['per_page' => 2]));

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3);
    });

    it('shows the email and the admin flag of every user to an admin', function () {
        actingAsAdmin();
        $user = User::factory()->create(['email' => 'ada@lovelace.test', 'created_at' => now()->addMinute()]);

        $response = $this->getJson(route('users.index'));

        $response->assertOk()
            ->assertJsonPath('data.0.id', $user->id)
            ->assertJsonPath('data.0.attributes.email', 'ada@lovelace.test')
            ->assertJsonPath('data.0.attributes.is_admin', false);
    });

    it('returns 422 when more than 100 users per page are requested', function () {
        actingAsAdmin();

        $response = $this->getJson(route('users.index', ['per_page' => 101]));

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['per_page' => 'The per page field must not be greater than 100.']);
    });

    it('filters users by name case-insensitively without splitting the term on commas', function () {
        actingAsAdmin();
        $user = User::factory()->create(['name' => 'Martin Luther King, Jr.']);
        User::factory()->create(['name' => 'Billie Jean King']);

        $response = $this->getJson(route('users.index', ['filter' => ['name' => 'KING, JR']]));

        $response->assertOk()->assertJsonPath('data.*.id', [$user->id]);
    });

    it('filters users by email', function () {
        actingAsAdmin();
        $user = User::factory()->create(['email' => 'ada@lovelace.test']);
        User::factory()->create(['email' => 'alan@turing.test']);

        $response = $this->getJson(route('users.index', ['filter' => ['email' => 'lovelace']]));

        $response->assertOk()->assertJsonPath('data.*.id', [$user->id]);
    });

    it('returns only admins when admin is 1', function () {
        $admin = actingAsAdmin();
        User::factory()->create();

        $response = $this->getJson(route('users.index', ['filter' => ['admin' => 1]]));

        $response->assertOk()->assertJsonPath('data.*.id', [$admin->id]);
    });

    it('returns only regular users when admin is 0', function () {
        actingAsAdmin();
        $user = User::factory()->create();

        $response = $this->getJson(route('users.index', ['filter' => ['admin' => 0]]));

        $response->assertOk()->assertJsonPath('data.*.id', [$user->id]);
    });

    it('sorts users by newest first by default', function () {
        $admin = actingAsAdmin();
        $newer = User::factory()->create(['created_at' => now()->addDay()]);
        $older = User::factory()->create(['created_at' => now()->subDay()]);

        $response = $this->getJson(route('users.index'));

        $response->assertOk()->assertJsonPath('data.*.id', [$newer->id, $admin->id, $older->id]);
    });

    it('sorts users by email', function () {
        actingAsAdmin();
        $bob = User::factory()->create(['email' => 'bob@example.test']);
        $alice = User::factory()->create(['email' => 'alice@example.test']);

        $response = $this->getJson(route('users.index', ['filter' => ['admin' => 0], 'sort' => 'email']));

        $response->assertOk()->assertJsonPath('data.*.id', [$alice->id, $bob->id]);
    });

    it('returns 400 when the query asks for something that is not allowed', function (array $query) {
        actingAsAdmin();

        $response = $this->getJson(route('users.index', $query));

        $response->assertBadRequest();
    })->with([
        'unknown filter' => [['filter' => ['password' => 'secret']]],
        'unknown sort' => [['sort' => 'password']],
    ]);

    it('returns 422 when a query value is invalid', function (array $query, string $field, string $message) {
        actingAsAdmin();

        $response = $this->getJson(route('users.index', $query));

        $response->assertUnprocessable()->assertJsonApiValidationErrors([$field => $message]);
    })->with([
        'page below 1' => [['page' => 0], 'page', 'The page field must be at least 1.'],
        'page that is not an integer' => [['page' => 'abc'], 'page', 'The page field must be an integer.'],
        'name longer than 255 characters' => [['filter' => ['name' => str_repeat('a', 256)]], 'filter.name', 'The filter.name field must not be greater than 255 characters.'],
        'email longer than 255 characters' => [['filter' => ['email' => str_repeat('a', 256)]], 'filter.email', 'The filter.email field must not be greater than 255 characters.'],
        'admin that is not a boolean' => [['filter' => ['admin' => 'maybe']], 'filter.admin', 'The selected filter.admin is invalid.'],
    ]);
});

describe('show', function () {
    it('returns 401 when no token is provided', function () {
        $user = User::factory()->create();

        $response = $this->getJson(route('users.show', $user));

        $response->assertUnauthorized();
    });

    it('returns any user with their email and admin flag to an admin', function () {
        $this->travelTo('2026-01-01 10:00:00');
        actingAsAdmin();
        $user = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@lovelace.test']);

        $response = $this->getJson(route('users.show', $user));

        $response->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.attributes', [
                'name' => 'Ada Lovelace',
                'email' => 'ada@lovelace.test',
                'email_verified_at' => '2026-01-01T10:00:00.000000Z',
                'is_admin' => false,
                'created_at' => '2026-01-01T10:00:00.000000Z',
                'updated_at' => '2026-01-01T10:00:00.000000Z',
            ]);
    });

    it('lets a regular user view their own account', function () {
        $user = actingAsUser();

        $response = $this->getJson(route('users.show', $user));

        $response->assertOk()->assertJsonPath('data.attributes.email', $user->email);
    });

    it('returns 403 when a regular user views another user', function () {
        actingAsUser();
        $otherUser = User::factory()->create();

        $response = $this->getJson(route('users.show', $otherUser));

        $response->assertForbidden();
    });

    it('returns 404 when the user does not exist', function () {
        actingAsAdmin();

        $response = $this->getJson(route('users.show', (string) Str::uuid7()));

        $response->assertNotFound();
    });
});

describe('update', function () {
    it('returns 401 when no token is provided', function () {
        $user = User::factory()->create(['name' => 'Ada Lovelace']);

        $response = $this->patchJson(route('users.update', $user), ['name' => 'Someone Else']);

        $response->assertUnauthorized();
        expect($user->fresh()->name)->toBe('Ada Lovelace');
    });

    it('updates the name and email of a user for an admin', function () {
        actingAsAdmin();
        $user = User::factory()->create(['name' => 'Ada Byron', 'email' => 'ada@byron.test']);

        $response = $this->patchJson(route('users.update', $user), [
            'name' => 'Ada Lovelace',
            'email' => 'ada@lovelace.test',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.attributes.name', 'Ada Lovelace')
            ->assertJsonPath('data.attributes.email', 'ada@lovelace.test');
        expect($user->fresh())
            ->name->toBe('Ada Lovelace')
            ->email->toBe('ada@lovelace.test');
    });

    it('lowercases the email', function () {
        actingAsAdmin();
        $user = User::factory()->create();

        $response = $this->patchJson(route('users.update', $user), ['email' => 'Ada@Lovelace.TEST']);

        $response->assertOk();
        expect($user->fresh()->email)->toBe('ada@lovelace.test');
    });

    it('lets an admin send back the user\'s current email', function () {
        actingAsAdmin();
        $user = User::factory()->create(['email' => 'ada@lovelace.test']);

        $response = $this->patchJson(route('users.update', $user), ['email' => 'ada@lovelace.test']);

        $response->assertOk();
    });

    it('promotes a user to admin', function () {
        actingAsAdmin();
        $user = User::factory()->create();

        $response = $this->patchJson(route('users.update', $user), ['is_admin' => true]);

        $response->assertOk()->assertJsonPath('data.attributes.is_admin', true);
        expect($user->fresh()->isAdmin())->toBeTrue();
    });

    it('demotes another admin to a regular user', function () {
        actingAsAdmin();
        $otherAdmin = User::factory()->admin()->create();

        $response = $this->patchJson(route('users.update', $otherAdmin), ['is_admin' => false]);

        $response->assertOk()->assertJsonPath('data.attributes.is_admin', false);
        expect($otherAdmin->fresh()->isAdmin())->toBeFalse();
    });

    it('lets an admin demote themselves while another admin remains', function () {
        $admin = actingAsAdmin();
        User::factory()->admin()->create();

        $response = $this->patchJson(route('users.update', $admin), ['is_admin' => false]);

        $response->assertOk();
        expect($admin->fresh()->isAdmin())->toBeFalse();
    });

    it('returns 409 and changes nothing when the last admin demotes themselves', function () {
        $admin = actingAsAdmin();
        $originalName = $admin->name;

        $response = $this->patchJson(route('users.update', $admin), ['name' => 'Renamed', 'is_admin' => false]);

        $response->assertConflict()
            ->assertJsonPath('errors.0.detail', 'The last admin cannot be demoted.');
        expect($admin->fresh())
            ->isAdmin()->toBeTrue()
            ->name->toBe($originalName);
    });

    it('lets the last admin rename themselves', function () {
        $admin = actingAsAdmin();

        $response = $this->patchJson(route('users.update', $admin), ['name' => 'Renamed', 'is_admin' => true]);

        $response->assertOk();
        expect($admin->fresh())
            ->isAdmin()->toBeTrue()
            ->name->toBe('Renamed');
    });

    it('returns 403 when a regular user tries to promote themselves', function () {
        $user = actingAsUser();

        $response = $this->patchJson(route('users.update', $user), ['is_admin' => true]);

        $response->assertForbidden();
        expect($user->fresh()->isAdmin())->toBeFalse();
    });

    it('returns 403 when a regular user updates another user', function () {
        actingAsUser();
        $otherUser = User::factory()->create(['name' => 'Ada Lovelace']);

        $response = $this->patchJson(route('users.update', $otherUser), ['name' => 'Someone Else']);

        $response->assertForbidden();
        expect($otherUser->fresh()->name)->toBe('Ada Lovelace');
    });

    it('returns 404 when the user does not exist', function () {
        actingAsAdmin();

        $response = $this->patchJson(route('users.update', (string) Str::uuid7()), ['name' => 'Ada Lovelace']);

        $response->assertNotFound();
    });

    it('returns 422 when another user already has the email, whatever its case', function () {
        actingAsAdmin();
        User::factory()->create(['email' => 'ada@lovelace.test']);
        $user = User::factory()->create(['email' => 'alan@turing.test']);

        $response = $this->patchJson(route('users.update', $user), ['email' => 'ADA@lovelace.test']);

        $response->assertUnprocessable()
            ->assertJsonApiValidationErrors(['email' => 'The email has already been taken.']);
        expect($user->fresh()->email)->toBe('alan@turing.test');
    });

    it('returns 422 when a field is invalid', function (string $field, mixed $value, string $message) {
        actingAsAdmin();
        $user = User::factory()->create();

        $response = $this->patchJson(route('users.update', $user), [$field => $value]);

        $response->assertUnprocessable()->assertJsonApiValidationErrors([$field => $message]);
    })->with([
        'name that is not a string' => ['name', ['Ada'], 'The name field must be a string.'],
        'name longer than 255 characters' => ['name', str_repeat('a', 256), 'The name field must not be greater than 255 characters.'],
        'email that is not an email' => ['email', 'not-an-email', 'The email field must be a valid email address.'],
        'email longer than 255 characters' => ['email', str_repeat('a', 50).'@'.str_repeat('b', 200).'.test', 'The email field must not be greater than 255 characters.'],
        'admin flag that is not a boolean' => ['is_admin', 'yes', 'The is admin field must be true or false.'],
    ]);
});

describe('destroy', function () {
    it('returns 401 when no token is provided', function () {
        $user = User::factory()->create();

        $response = $this->deleteJson(route('users.destroy', $user));

        $response->assertUnauthorized();
        $this->assertModelExists($user);
    });

    it('deletes a user and revokes their tokens for an admin', function () {
        actingAsAdmin();
        $user = User::factory()->create();
        $user->createToken('auth_token');

        $response = $this->deleteJson(route('users.destroy', $user));

        $response->assertNoContent();
        $this->assertSoftDeleted($user);
        $this->assertDatabaseEmpty('personal_access_tokens');
    });

    it('soft deletes the authors and quotes of a deleted user with the account', function () {
        actingAsAdmin();
        $user = User::factory()->create();
        $author = Author::factory()->for($user, 'creator')->create();
        $quote = Quote::factory()->for($author)->for($user, 'creator')->create();

        $response = $this->deleteJson(route('users.destroy', $user));

        $response->assertNoContent();
        $this->assertSoftDeleted($author);
        $this->assertSoftDeleted($quote);
    });

    it('lets an admin delete another admin', function () {
        actingAsAdmin();
        $otherAdmin = User::factory()->admin()->create();

        $response = $this->deleteJson(route('users.destroy', $otherAdmin));

        $response->assertNoContent();
        $this->assertSoftDeleted($otherAdmin);
    });

    it('returns 409 when the last admin deletes themselves', function () {
        $admin = actingAsAdmin();

        $response = $this->deleteJson(route('users.destroy', $admin));

        $response->assertConflict()
            ->assertJsonPath('errors.0.detail', 'The last admin cannot be deleted.');
        $this->assertModelExists($admin);
    });

    it('returns 403 when a regular user deletes their own account', function () {
        $user = actingAsUser();

        $response = $this->deleteJson(route('users.destroy', $user));

        $response->assertForbidden();
        $this->assertModelExists($user);
    });

    it('returns 403 when a regular user deletes another user', function () {
        actingAsUser();
        $otherUser = User::factory()->create();

        $response = $this->deleteJson(route('users.destroy', $otherUser));

        $response->assertForbidden();
        $this->assertModelExists($otherUser);
    });

    it('returns 404 when the user does not exist', function () {
        actingAsAdmin();

        $response = $this->deleteJson(route('users.destroy', (string) Str::uuid7()));

        $response->assertNotFound();
    });
});
