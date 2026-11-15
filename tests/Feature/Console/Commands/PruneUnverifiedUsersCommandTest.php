<?php

use App\Models\User;

it('deletes the unverified accounts older than UNVERIFIED_ACCOUNTS_RETENTION_DAYS', function () {
    $this->travelTo('2026-06-01 12:00:00');
    config(['accounts.unverified_retention_days' => 7]);
    $oldUser = User::factory()->unverified()->create(['created_at' => '2026-05-25 11:59:59']);
    $user = User::factory()->unverified()->create(['created_at' => '2026-05-25 12:00:00']);

    $this->artisan('app:prune-unverified-users')
        ->expectsOutputToContain('Deleted 1 unverified account older than 7 days.')
        ->assertSuccessful();

    $this->assertDatabaseMissing('users', ['id' => $oldUser->id]);
    $this->assertModelExists($user);
});

it('keeps an account that was just created when the command is run by hand', function () {
    config(['accounts.unverified_retention_days' => 7]);
    $user = User::factory()->unverified()->create();

    $this->artisan('app:prune-unverified-users')
        ->expectsOutputToContain('Deleted 0 unverified accounts older than 7 days.')
        ->assertSuccessful();

    $this->assertModelExists($user);
});

it('keeps unverified accounts forever when UNVERIFIED_ACCOUNTS_RETENTION_DAYS is null', function () {
    config(['accounts.unverified_retention_days' => null]);
    $user = User::factory()->unverified()->create(['created_at' => '2000-01-01 00:00:00']);

    $this->artisan('app:prune-unverified-users')
        ->expectsOutputToContain('Unverified accounts are kept forever (UNVERIFIED_ACCOUNTS_RETENTION_DAYS is null), so nothing was deleted.')
        ->assertSuccessful();

    $this->assertModelExists($user);
});

it('fails without deleting anything when UNVERIFIED_ACCOUNTS_RETENTION_DAYS is below 1 day', function () {
    config(['accounts.unverified_retention_days' => 0]);
    $user = User::factory()->unverified()->create(['created_at' => '2000-01-01 00:00:00']);

    $this->artisan('app:prune-unverified-users')
        ->expectsOutputToContain('UNVERIFIED_ACCOUNTS_RETENTION_DAYS must be at least 1 day, or null to keep unverified accounts forever.')
        ->assertFailed();

    $this->assertModelExists($user);
});
