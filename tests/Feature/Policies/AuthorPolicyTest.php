<?php

use App\Models\Author;
use App\Models\User;

it('lets any user list, view and create authors', function () {
    $user = User::factory()->create();
    $author = Author::factory()->create();

    expect($user->can('viewAny', Author::class))->toBeTrue();
    expect($user->can('view', $author))->toBeTrue();
    expect($user->can('create', Author::class))->toBeTrue();
});

it('lets the owner update and delete their author', function (string $ability) {
    $owner = User::factory()->create();
    $author = Author::factory()->for($owner, 'creator')->create();

    expect($owner->can($ability, $author))->toBeTrue();
})->with(['update', 'delete']);

it('forbids other users from updating and deleting an author', function (string $ability) {
    $user = User::factory()->create();
    $author = Author::factory()->create();

    expect($user->can($ability, $author))->toBeFalse();
})->with(['update', 'delete']);

it('forbids the owner from restoring and force deleting their author', function (string $ability) {
    $owner = User::factory()->create();
    $author = Author::factory()->for($owner, 'creator')->create();

    expect($owner->can($ability, $author))->toBeFalse();
})->with(['restore', 'forceDelete']);

it('lets an admin do anything to any author', function (string $ability) {
    $admin = User::factory()->admin()->create();
    $author = Author::factory()->create();

    expect($admin->can($ability, $author))->toBeTrue();
})->with(['view', 'update', 'delete', 'restore', 'forceDelete']);
