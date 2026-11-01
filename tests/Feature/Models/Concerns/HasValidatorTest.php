<?php

use App\Models\Author;
use App\Models\User;

it('marks the model as validated by the given user', function () {
    $this->freezeSecond();
    $admin = User::factory()->admin()->create();
    $author = Author::factory()->create();

    $author->validateBy($admin);

    expect($author->fresh())
        ->isValidated()->toBeTrue()
        ->validated_by->toBe($admin->id)
        ->validated_at->toEqual(now());
});

it('marks the model as validated by the authenticated user when no user is given', function () {
    $admin = actingAsAdmin();
    $author = Author::factory()->create();

    $author->validateBy();

    expect($author->fresh()->validated_by)->toBe($admin->id);
});

it('does nothing when no user is given and nobody is authenticated', function () {
    $author = Author::factory()->create();

    $author->validateBy();

    expect($author->fresh()->isValidated())->toBeFalse();
});

it('removes the validation', function () {
    $author = Author::factory()->validated()->create();

    $author->unvalidate();

    expect($author->fresh())
        ->isValidated()->toBeFalse()
        ->validated_by->toBeNull()
        ->validated_at->toBeNull();
});

it('scopes the query to validated or not validated records', function () {
    $validated = Author::factory()->validated()->create();
    $notValidated = Author::factory()->create();

    expect(Author::query()->validated()->get()->modelKeys())->toBe([$validated->id]);
    expect(Author::query()->notValidated()->get()->modelKeys())->toBe([$notValidated->id]);
});
