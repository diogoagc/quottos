<?php

use App\Models\Author;
use App\Models\User;

it('makes the authenticated user the creator', function () {
    $user = actingAsUser();

    $author = Author::factory()->create(['created_by' => null]);

    expect($author->created_by)->toBe($user->id);
});

it('keeps a creator that was given', function () {
    actingAsUser();
    $creator = User::factory()->create();

    $author = Author::factory()->for($creator, 'creator')->create();

    expect($author->created_by)->toBe($creator->id);
});

it('leaves the creator empty when nobody is authenticated', function () {
    $author = Author::factory()->create(['created_by' => null]);

    expect($author->created_by)->toBeNull();
});

it('scopes the query to the records a user created', function () {
    $user = User::factory()->create();
    $author = Author::factory()->for($user, 'creator')->create();
    Author::factory()->create();

    $authors = Author::query()->ownedBy($user)->get();

    expect($authors->modelKeys())->toBe([$author->id]);
});
