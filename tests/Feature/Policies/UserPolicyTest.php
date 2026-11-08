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
