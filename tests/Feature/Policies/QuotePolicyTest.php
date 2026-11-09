<?php

use App\Models\Category;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('lets any user list and create quotes', function () {
    $user = User::factory()->create();

    expect($user->can('viewAny', Quote::class))->toBeTrue();
    expect($user->can('create', Quote::class))->toBeTrue();
});

it('lets a user view their own quote whatever its status', function (string $state) {
    $owner = User::factory()->create();
    $quote = Quote::factory()->for($owner, 'creator')->{$state}()->create();

    expect($owner->can('view', $quote))->toBeTrue();
})->with(['approved', 'rejected']);

it('lets a user view another user\'s published quote', function () {
    $user = User::factory()->create();
    $quote = Quote::factory()->published()->hasAttached(Category::factory()->approved())->create();

    expect($user->can('view', $quote))->toBeTrue();
});

it('hides another user\'s quote that is not published as not found', function (string $ability, Quote $quote) {
    $user = User::factory()->create();

    $response = Gate::forUser($user)->inspect($ability, $quote);

    expect($response->denied())->toBeTrue();
    expect($response->status())->toBe(404);
})->with(['view', 'update', 'delete', 'moderate'])->with([
    'pending' => fn (): Quote => Quote::factory()->create(),
    'rejected' => fn (): Quote => Quote::factory()->rejected()->create(),
    'approved with a pending author' => fn (): Quote => Quote::factory()->approved()->create(),
    'published with a rejected category' => fn (): Quote => Quote::factory()->published()->hasAttached(Category::factory()->rejected())->create(),
]);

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

it('forbids other users from updating, deleting and moderating a published quote with a 403', function (string $ability) {
    $user = User::factory()->create();
    $quote = Quote::factory()->published()->create();

    $response = Gate::forUser($user)->inspect($ability, $quote);

    expect($response->denied())->toBeTrue();
    expect($response->status())->toBeNull();
})->with(['update', 'delete', 'moderate']);

it('forbids the owner from moderating, restoring and force deleting their quote', function (string $ability) {
    $owner = User::factory()->create();
    $quote = Quote::factory()->for($owner, 'creator')->create();

    expect($owner->can($ability, $quote))->toBeFalse();
})->with(['moderate', 'restore', 'forceDelete']);

it('lets an admin do anything to any quote', function (string $ability) {
    $admin = User::factory()->admin()->create();
    $quote = Quote::factory()->rejected()->create();

    expect($admin->can($ability, $quote))->toBeTrue();
})->with(['view', 'update', 'delete', 'moderate', 'restore', 'forceDelete']);
