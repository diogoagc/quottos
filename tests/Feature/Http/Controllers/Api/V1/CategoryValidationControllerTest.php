<?php

use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Str;

describe('store', function () {
    it('returns 401 when no token is provided', function () {
        $category = Category::factory()->create();

        $response = $this->postJson(route('categories.validation.store', $category));

        $response->assertUnauthorized();
        expect($category->fresh()->isValidated())->toBeFalse();
    });

    it('validates a category for an admin', function () {
        $this->travelTo('2026-01-01 10:00:00');
        $admin = actingAsAdmin();
        $category = Category::factory()->create();

        $response = $this->postJson(route('categories.validation.store', $category));

        $response->assertOk()->assertJsonPath('data.attributes.is_validated', true);
        expect($category->fresh())
            ->validated_by->toBe($admin->id)
            ->validated_at->toEqual(now());
    });

    it('keeps the first validator when the category is already validated', function () {
        actingAsAdmin();
        $firstValidator = User::factory()->admin()->create();
        $category = Category::factory()->validated($firstValidator)->create(['validated_at' => '2026-01-01 10:00:00']);

        $response = $this->postJson(route('categories.validation.store', $category));

        $response->assertOk()->assertJsonPath('data.attributes.is_validated', true);
        expect($category->fresh())
            ->validated_by->toBe($firstValidator->id)
            ->validated_at->toEqual(now()->parse('2026-01-01 10:00:00'));
    });

    it('returns 403 when the user owns the category but is not an admin', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->create();

        $response = $this->postJson(route('categories.validation.store', $category));

        $response->assertForbidden();
        expect($category->fresh()->isValidated())->toBeFalse();
    });

    it('returns 404 when the category belongs to another user', function () {
        actingAsUser();
        $category = Category::factory()->create();

        $response = $this->postJson(route('categories.validation.store', $category));

        $response->assertNotFound();
        expect($category->fresh()->isValidated())->toBeFalse();
    });

    it('returns 404 when the category does not exist', function () {
        actingAsAdmin();

        $response = $this->postJson(route('categories.validation.store', (string) Str::uuid7()));

        $response->assertNotFound();
    });
});

describe('destroy', function () {
    it('returns 401 when no token is provided', function () {
        $category = Category::factory()->validated()->create();

        $response = $this->deleteJson(route('categories.validation.destroy', $category));

        $response->assertUnauthorized();
        expect($category->fresh()->isValidated())->toBeTrue();
    });

    it('removes the validation of a category for an admin', function () {
        actingAsAdmin();
        $category = Category::factory()->validated()->create();

        $response = $this->deleteJson(route('categories.validation.destroy', $category));

        $response->assertNoContent();
        expect($category->fresh())
            ->validated_by->toBeNull()
            ->validated_at->toBeNull();
    });

    it('returns 403 when the user owns the category but is not an admin', function () {
        $user = actingAsUser();
        $category = Category::factory()->for($user, 'creator')->validated()->create();

        $response = $this->deleteJson(route('categories.validation.destroy', $category));

        $response->assertForbidden();
        expect($category->fresh()->isValidated())->toBeTrue();
    });

    it('returns 404 when the category belongs to another user', function () {
        actingAsUser();
        $category = Category::factory()->validated()->create();

        $response = $this->deleteJson(route('categories.validation.destroy', $category));

        $response->assertNotFound();
        expect($category->fresh()->isValidated())->toBeTrue();
    });

    it('returns 404 when the category does not exist', function () {
        actingAsAdmin();

        $response = $this->deleteJson(route('categories.validation.destroy', (string) Str::uuid7()));

        $response->assertNotFound();
    });
});
