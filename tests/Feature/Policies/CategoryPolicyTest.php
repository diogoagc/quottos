<?php

use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('lets any user list and create categories', function () {
    $user = User::factory()->create();

    expect($user->can('viewAny', Category::class))->toBeTrue();
    expect($user->can('create', Category::class))->toBeTrue();
});

it('lets the owner view, update and delete their category', function (string $ability) {
    $owner = User::factory()->create();
    $category = Category::factory()->for($owner, 'creator')->create();

    expect($owner->can($ability, $category))->toBeTrue();
})->with(['view', 'update', 'delete']);

it('hides a category from other users as not found', function (string $ability) {
    $user = User::factory()->create();
    $category = Category::factory()->create();

    $response = Gate::forUser($user)->inspect($ability, $category);

    expect($response->denied())->toBeTrue();
    expect($response->status())->toBe(404);
})->with(['view', 'update', 'delete', 'validate']);

it('forbids the owner from validating their category with a 403, since it is no secret to them', function () {
    $owner = User::factory()->create();
    $category = Category::factory()->for($owner, 'creator')->create();

    $response = Gate::forUser($owner)->inspect('validate', $category);

    expect($response->denied())->toBeTrue();
    expect($response->status())->toBeNull();
});

it('forbids the owner from restoring and force deleting their category', function (string $ability) {
    $owner = User::factory()->create();
    $category = Category::factory()->for($owner, 'creator')->create();

    expect($owner->can($ability, $category))->toBeFalse();
})->with(['restore', 'forceDelete']);

it('lets an admin do anything to any category', function (string $ability) {
    $admin = User::factory()->admin()->create();
    $category = Category::factory()->create();

    expect($admin->can($ability, $category))->toBeTrue();
})->with(['view', 'update', 'delete', 'validate', 'restore', 'forceDelete']);
