<?php

use App\Models\User;

it('lets a user view their own account', function () {
    $user = User::factory()->create();

    expect($user->can('view', $user))->toBeTrue();
});

it('forbids a user from viewing the account of another user', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    expect($user->can('view', $otherUser))->toBeFalse();
});

it('lets an admin view the account of any user', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    expect($admin->can('view', $user))->toBeTrue();
});

it('forbids a user from listing the users', function () {
    $user = User::factory()->create();

    expect($user->can('viewAny', User::class))->toBeFalse();
});

it('forbids a user from updating or deleting any account, including their own', function (string $ability) {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    expect($user->can($ability, $user))->toBeFalse();
    expect($user->can($ability, $otherUser))->toBeFalse();
})->with(['update', 'delete']);

it('lets an admin list the users and update or delete any account', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    expect($admin->can('viewAny', User::class))->toBeTrue();
    expect($admin->can('update', $user))->toBeTrue();
    expect($admin->can('delete', $user))->toBeTrue();
});
