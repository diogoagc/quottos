<?php

use App\Models\Category;
use App\Models\User;

it('lets any user list, view and create categories', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create();

    expect($user->can('viewAny', Category::class))->toBeTrue();
    expect($user->can('view', $category))->toBeTrue();
    expect($user->can('create', Category::class))->toBeTrue();
});

it('lets the owner update and delete their category', function (string $ability) {
    $owner = User::factory()->create();
    $category = Category::factory()->for($owner, 'creator')->create();

    expect($owner->can($ability, $category))->toBeTrue();
})->with(['update', 'delete']);

it('forbids other users from updating and deleting a category', function (string $ability) {
    $user = User::factory()->create();
    $category = Category::factory()->create();

    expect($user->can($ability, $category))->toBeFalse();
})->with(['update', 'delete']);

it('forbids the owner from restoring and force deleting their category', function (string $ability) {
    $owner = User::factory()->create();
    $category = Category::factory()->for($owner, 'creator')->create();

    expect($owner->can($ability, $category))->toBeFalse();
})->with(['restore', 'forceDelete']);

it('lets an admin do anything to any category', function (string $ability) {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();

    expect($admin->can($ability, $category))->toBeTrue();
})->with(['view', 'update', 'delete', 'restore', 'forceDelete']);
