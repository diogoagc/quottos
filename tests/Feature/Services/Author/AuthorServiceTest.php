<?php

use App\Dtos\Author\StoreAuthorDto;
use App\Dtos\Author\UpdateAuthorDto;
use App\Models\Author;
use App\Services\Author\AuthorService;
use Illuminate\Validation\ValidationException;

/**
 * These calls skip the request, so the duplicate name reaches the unique index the way it does when two requests race
 * past `UniqueNameForOwner`.
 */
describe('create', function () {
    it('throws the unique rule\'s error on name when the index refuses a duplicate name', function () {
        $user = actingAsUser();
        Author::factory()->for($user, 'creator')->create(['name' => 'Albert Einstein']);

        $create = fn (): Author => app(AuthorService::class)->create($user, new StoreAuthorDto(name: 'albert einstein'));

        expect($create)->toThrow(function (ValidationException $exception) {
            expect($exception->errors())->toBe(['name' => ['The name has already been taken.']]);
        });
        $this->assertDatabaseCount('authors', 1);
    });
});

describe('update', function () {
    it('throws the unique rule\'s error on name when the index refuses a duplicate name', function () {
        $user = actingAsUser();
        Author::factory()->for($user, 'creator')->create(['name' => 'Albert Einstein']);
        $author = Author::factory()->for($user, 'creator')->create(['name' => 'Isaac Newton']);

        $update = fn (): Author => app(AuthorService::class)->update($author, new UpdateAuthorDto(name: 'ALBERT EINSTEIN'));

        expect($update)->toThrow(function (ValidationException $exception) {
            expect($exception->errors())->toBe(['name' => ['The name has already been taken.']]);
        });
        expect($author->fresh()->name)->toBe('Isaac Newton');
    });
});
