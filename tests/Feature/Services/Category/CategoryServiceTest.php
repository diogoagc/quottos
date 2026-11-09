<?php

use App\Dtos\Category\StoreCategoryDto;
use App\Dtos\Category\UpdateCategoryDto;
use App\Models\Category;
use App\Services\Category\CategoryService;
use Illuminate\Validation\ValidationException;

/**
 * These calls skip the request, so the duplicate name reaches the unique index the way it does when two requests race
 * past `UniqueNameForOwner`.
 */
describe('create', function () {
    it('throws the unique rule\'s error on name when the index refuses a duplicate name', function () {
        $user = actingAsUser();
        Category::factory()->for($user, 'creator')->create(['name' => 'Physics']);

        $create = fn (): Category => app(CategoryService::class)->create($user, new StoreCategoryDto(name: 'physics'));

        expect($create)->toThrow(function (ValidationException $exception) {
            expect($exception->errors())->toBe(['name' => ['The name has already been taken.']]);
        });
        $this->assertDatabaseCount('categories', 1);
    });
});

describe('update', function () {
    it('throws the unique rule\'s error on name when the index refuses a duplicate name', function () {
        $user = actingAsUser();
        Category::factory()->for($user, 'creator')->create(['name' => 'Physics']);
        $category = Category::factory()->for($user, 'creator')->create(['name' => 'Biology']);

        $update = fn (): Category => app(CategoryService::class)->update($category, new UpdateCategoryDto(name: 'PHYSICS'));

        expect($update)->toThrow(function (ValidationException $exception) {
            expect($exception->errors())->toBe(['name' => ['The name has already been taken.']]);
        });
        expect($category->fresh()->name)->toBe('Biology');
    });
});
