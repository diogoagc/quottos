<?php

use App\Models\User;

it('promotes a registered user to admin', function () {
    $user = User::factory()->create(['email' => 'jane@example.com']);

    $this->artisan('app:make-admin', ['email' => 'jane@example.com'])
        ->expectsOutputToContain('User [jane@example.com] is now an admin.')
        ->assertSuccessful();

    expect($user->fresh()->isAdmin())->toBeTrue();
});

it('finds the user whatever the case of the email typed', function () {
    $user = User::factory()->create(['email' => 'jane@example.com']);

    $this->artisan('app:make-admin', ['email' => 'Jane@Example.com'])
        ->expectsOutputToContain('User [jane@example.com] is now an admin.')
        ->assertSuccessful();

    expect($user->fresh()->isAdmin())->toBeTrue();
});

it('leaves an admin unchanged', function () {
    User::factory()->admin()->create(['email' => 'jane@example.com']);

    $this->artisan('app:make-admin', ['email' => 'jane@example.com'])
        ->expectsOutputToContain('User [jane@example.com] is already an admin.')
        ->assertSuccessful();
});

it('fails when no user has the email', function () {
    $this->artisan('app:make-admin', ['email' => 'nobody@example.com'])
        ->expectsOutputToContain('No user found with the email [nobody@example.com].')
        ->assertFailed();
});
