<?php

use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('lets any user list, view and create quotes', function () {
    $user = User::factory()->create();
    $quote = Quote::factory()->create();

    expect($user->can('viewAny', Quote::class))->toBeTrue();
    expect($user->can('view', $quote))->toBeTrue();
    expect($user->can('create', Quote::class))->toBeTrue();
});

it('lets a guest and any user get a random quote', function () {
    $user = User::factory()->create();

    expect(Gate::forUser(null)->allows('viewRandom', Quote::class))->toBeTrue();
    expect($user->can('viewRandom', Quote::class))->toBeTrue();
});

it('lets the owner update and delete their quote', function (string $ability) {
    $owner = User::factory()->create();
    $quote = Quote::factory()->for($owner, 'creator')->create();

    expect($owner->can($ability, $quote))->toBeTrue();
})->with(['update', 'delete']);

it('forbids other users from updating, deleting and moderating a quote', function (string $ability) {
    $user = User::factory()->create();
    $quote = Quote::factory()->create();

    expect($user->can($ability, $quote))->toBeFalse();
})->with(['update', 'delete', 'moderate']);

it('forbids the owner from moderating, restoring and force deleting their quote', function (string $ability) {
    $owner = User::factory()->create();
    $quote = Quote::factory()->for($owner, 'creator')->create();

    expect($owner->can($ability, $quote))->toBeFalse();
})->with(['moderate', 'restore', 'forceDelete']);

it('lets an admin do anything to any quote', function (string $ability) {
    $admin = User::factory()->admin()->create();
    $quote = Quote::factory()->create();

    expect($admin->can($ability, $quote))->toBeTrue();
})->with(['view', 'update', 'delete', 'moderate', 'restore', 'forceDelete']);
