<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('is not an admin by default', function () {
    $user = User::factory()->create();

    expect($user->isAdmin())->toBeFalse();
});

it('is an admin when flagged as one', function () {
    $user = User::factory()->admin()->create();

    expect($user->isAdmin())->toBeTrue();
});

it('hashes the password', function () {
    $user = User::factory()->create(['password' => 'secret']);

    expect($user->password)->not->toBe('secret');
    expect(Hash::check('secret', $user->password))->toBeTrue();
});

it('hides the password and remember token when serialized', function () {
    $user = User::factory()->create();

    expect($user->toArray())->not->toHaveKeys(['password', 'remember_token']);
});
