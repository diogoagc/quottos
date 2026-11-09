<?php

use App\Models\Author;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('lets any user list and create authors', function () {
    $user = User::factory()->create();

    expect($user->can('viewAny', Author::class))->toBeTrue();
    expect($user->can('create', Author::class))->toBeTrue();
});

it('lets the owner view, update and delete their author', function (string $ability) {
    $owner = User::factory()->create();
    $author = Author::factory()->for($owner, 'creator')->create();

    expect($owner->can($ability, $author))->toBeTrue();
})->with(['view', 'update', 'delete']);

it('hides an author from other users as not found', function (string $ability) {
    $user = User::factory()->create();
    $author = Author::factory()->create();

    $response = Gate::forUser($user)->inspect($ability, $author);

    expect($response->denied())->toBeTrue();
    expect($response->status())->toBe(404);
})->with(['view', 'update', 'delete', 'moderate']);

it('forbids the owner from moderating their author with a 403, since it is no secret to them', function () {
    $owner = User::factory()->create();
    $author = Author::factory()->for($owner, 'creator')->create();

    $response = Gate::forUser($owner)->inspect('moderate', $author);

    expect($response->denied())->toBeTrue();
    expect($response->status())->toBeNull();
});

it('forbids the owner from restoring and force deleting their author', function (string $ability) {
    $owner = User::factory()->create();
    $author = Author::factory()->for($owner, 'creator')->create();

    expect($owner->can($ability, $author))->toBeFalse();
})->with(['restore', 'forceDelete']);

it('lets an admin do anything to any author', function (string $ability) {
    $admin = User::factory()->admin()->create();
    $author = Author::factory()->create();

    expect($admin->can($ability, $author))->toBeTrue();
})->with(['view', 'update', 'delete', 'moderate', 'restore', 'forceDelete']);
