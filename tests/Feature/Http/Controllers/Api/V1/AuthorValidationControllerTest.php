<?php

use App\Models\Author;
use App\Models\User;
use Illuminate\Support\Str;

describe('store', function () {
    it('returns 401 when no token is provided', function () {
        $author = Author::factory()->create();

        $response = $this->postJson(route('authors.validation.store', $author));

        $response->assertUnauthorized();
        expect($author->fresh()->isValidated())->toBeFalse();
    });

    it('validates an author for an admin', function () {
        $this->travelTo('2026-01-01 10:00:00');
        $admin = actingAsAdmin();
        $author = Author::factory()->create();

        $response = $this->postJson(route('authors.validation.store', $author));

        $response->assertOk()->assertJsonPath('data.attributes.is_validated', true);
        expect($author->fresh())
            ->validated_by->toBe($admin->id)
            ->validated_at->toEqual(now());
    });

    it('keeps the first validator when the author is already validated', function () {
        actingAsAdmin();
        $firstValidator = User::factory()->admin()->create();
        $author = Author::factory()->validated($firstValidator)->create(['validated_at' => '2026-01-01 10:00:00']);

        $response = $this->postJson(route('authors.validation.store', $author));

        $response->assertOk()->assertJsonPath('data.attributes.is_validated', true);
        expect($author->fresh())
            ->validated_by->toBe($firstValidator->id)
            ->validated_at->toEqual(now()->parse('2026-01-01 10:00:00'));
    });

    it('returns 403 when the user owns the author but is not an admin', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->create();

        $response = $this->postJson(route('authors.validation.store', $author));

        $response->assertForbidden();
        expect($author->fresh()->isValidated())->toBeFalse();
    });

    it('returns 404 when the author belongs to another user', function () {
        actingAsUser();
        $author = Author::factory()->create();

        $response = $this->postJson(route('authors.validation.store', $author));

        $response->assertNotFound();
        expect($author->fresh()->isValidated())->toBeFalse();
    });

    it('returns 404 when the author does not exist', function () {
        actingAsAdmin();

        $response = $this->postJson(route('authors.validation.store', (string) Str::uuid7()));

        $response->assertNotFound();
    });
});

describe('destroy', function () {
    it('returns 401 when no token is provided', function () {
        $author = Author::factory()->validated()->create();

        $response = $this->deleteJson(route('authors.validation.destroy', $author));

        $response->assertUnauthorized();
        expect($author->fresh()->isValidated())->toBeTrue();
    });

    it('removes the validation of an author for an admin', function () {
        actingAsAdmin();
        $author = Author::factory()->validated()->create();

        $response = $this->deleteJson(route('authors.validation.destroy', $author));

        $response->assertNoContent();
        expect($author->fresh())
            ->validated_by->toBeNull()
            ->validated_at->toBeNull();
    });

    it('returns 403 when the user owns the author but is not an admin', function () {
        $user = actingAsUser();
        $author = Author::factory()->for($user, 'creator')->validated()->create();

        $response = $this->deleteJson(route('authors.validation.destroy', $author));

        $response->assertForbidden();
        expect($author->fresh()->isValidated())->toBeTrue();
    });

    it('returns 404 when the author belongs to another user', function () {
        actingAsUser();
        $author = Author::factory()->validated()->create();

        $response = $this->deleteJson(route('authors.validation.destroy', $author));

        $response->assertNotFound();
        expect($author->fresh()->isValidated())->toBeTrue();
    });

    it('returns 404 when the author does not exist', function () {
        actingAsAdmin();

        $response = $this->deleteJson(route('authors.validation.destroy', (string) Str::uuid7()));

        $response->assertNotFound();
    });
});
