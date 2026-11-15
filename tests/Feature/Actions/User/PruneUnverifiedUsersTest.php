<?php

use App\Actions\User\PruneUnverifiedUsers;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Password;

it('deletes for good the unverified accounts created before the date, and keeps the newer ones', function () {
    $oldUser = User::factory()->unverified()->create(['created_at' => '2026-05-31 23:59:59']);
    $user = User::factory()->unverified()->create(['created_at' => '2026-06-01 00:00:00']);

    $deleted = app(PruneUnverifiedUsers::class)->handle(Carbon::parse('2026-06-01 00:00:00'));

    expect($deleted)->toBe(1);
    $this->assertDatabaseMissing('users', ['id' => $oldUser->id]);
    $this->assertModelExists($user);
});

it('keeps :dataset, however old', function (Closure $createUser) {
    $user = $createUser();

    $deleted = app(PruneUnverifiedUsers::class)->handle(Carbon::parse('2026-06-01 00:00:00'));

    expect($deleted)->toBe(0);
    $this->assertDatabaseHas('users', ['id' => $user->id]);
})->with([
    'a verified account' => [fn (): User => User::factory()->create(['created_at' => '2026-01-01 00:00:00'])],
    'an unverified admin' => [fn (): User => User::factory()->unverified()->admin()->create(['created_at' => '2026-01-01 00:00:00'])],
    'a deleted unverified account, whose email stays taken' => [fn (): User => tap(User::factory()->unverified()->create(['created_at' => '2026-01-01 00:00:00']))->delete()],
]);

it('deletes the access tokens and password reset tokens of the accounts it deletes, and no one else\'s', function () {
    $oldUser = User::factory()->unverified()->create(['created_at' => '2026-01-01 00:00:00']);
    $oldUser->createToken('auth_token');
    Password::createToken($oldUser);
    $verifiedUser = User::factory()->create(['created_at' => '2026-01-01 00:00:00']);
    $verifiedUser->createToken('auth_token');
    Password::createToken($verifiedUser);

    app(PruneUnverifiedUsers::class)->handle(Carbon::parse('2026-06-01 00:00:00'));

    $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $oldUser->id]);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $oldUser->email]);
    $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $verifiedUser->id]);
    $this->assertDatabaseHas('password_reset_tokens', ['email' => $verifiedUser->email]);
});

it('frees the email, so it can be registered again', function () {
    User::factory()->unverified()->create(['email' => 'jane@example.com', 'created_at' => '2026-01-01 00:00:00']);

    app(PruneUnverifiedUsers::class)->handle(Carbon::parse('2026-06-01 00:00:00'));

    $response = $this->postJson(route('auth.register'), [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => 'secret',
        'password_confirmation' => 'secret',
    ]);

    $response->assertCreated();
});

it('deletes a backlog that takes more than one chunk', function () {
    User::factory()->unverified()->count(5)->create(['created_at' => '2026-01-01 00:00:00']);

    $deleted = (new PruneUnverifiedUsers(chunkSize: 2))->handle(Carbon::parse('2026-06-01 00:00:00'));

    expect($deleted)->toBe(5);
    $this->assertDatabaseEmpty('users');
});
