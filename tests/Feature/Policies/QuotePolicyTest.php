<?php

use App\Models\Quote;
use App\Models\User;

it('lets any user list, view and create quotes', function () {
    $user = User::factory()->create();
    $quote = Quote::factory()->create();

    expect($user->can('viewAny', Quote::class))->toBeTrue();
    expect($user->can('view', $quote))->toBeTrue();
    expect($user->can('create', Quote::class))->toBeTrue();
});

it('lets the owner update and delete their quote', function (string $ability) {
    $owner = User::factory()->create();
    $quote = Quote::factory()->for($owner, 'creator')->create();

    expect($owner->can($ability, $quote))->toBeTrue();
})->with(['update', 'delete']);

it('forbids other users from updating and deleting a quote', function (string $ability) {
    $user = User::factory()->create();
    $quote = Quote::factory()->create();

    expect($user->can($ability, $quote))->toBeFalse();
})->with(['update', 'delete']);

it('forbids the owner from restoring and force deleting their quote', function (string $ability) {
    $owner = User::factory()->create();
    $quote = Quote::factory()->for($owner, 'creator')->create();

    expect($owner->can($ability, $quote))->toBeFalse();
})->with(['restore', 'forceDelete']);

it('lets an admin do anything to any quote', function (string $ability) {
    $admin = User::factory()->admin()->create();
    $quote = Quote::factory()->create();

    expect($admin->can($ability, $quote))->toBeTrue();
})->with(['view', 'update', 'delete', 'restore', 'forceDelete']);
