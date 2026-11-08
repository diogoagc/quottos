<?php

use App\Models\Author;
use App\Models\User;

it('marks the model as validated by the given user, now', function () {
    $this->freezeSecond();
    $admin = User::factory()->admin()->create();
    $author = Author::factory()->create();

    $author->markAsValidatedBy($admin);

    expect($author)
        ->isValidated()->toBeTrue()
        ->validated_by->toBe($admin->id)
        ->validated_at->toEqual(now());
});

it('marks the model as not validated', function () {
    $author = Author::factory()->validated()->create();

    $author->markAsNotValidated();

    expect($author)
        ->isValidated()->toBeFalse()
        ->validated_by->toBeNull()
        ->validated_at->toBeNull();
});

it('leaves saving the validation to the caller', function () {
    $author = Author::factory()->create();

    $author->markAsValidatedBy(User::factory()->create());

    expect($author->isDirty(['validated_by', 'validated_at']))->toBeTrue();
    expect($author->fresh()->isValidated())->toBeFalse();
});

it('scopes the query to validated or not validated records', function () {
    $validated = Author::factory()->validated()->create();
    $notValidated = Author::factory()->create();

    expect(Author::query()->validated()->get()->modelKeys())->toBe([$validated->id]);
    expect(Author::query()->notValidated()->get()->modelKeys())->toBe([$notValidated->id]);
});
