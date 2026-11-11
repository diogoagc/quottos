<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('hashes passwords with Argon2id', function () {
    $user = User::factory()->create(['password' => 'correct horse battery staple']);

    expect(Hash::info($user->password)['algoName'])->toBe('argon2id');
});

it('rejects a password that only differs from the real one after its 72nd byte', function () {
    $hash = Hash::make(str_repeat('a', 72).'-real');

    expect(Hash::check(str_repeat('a', 72).'-guess', $hash))->toBeFalse();
});
