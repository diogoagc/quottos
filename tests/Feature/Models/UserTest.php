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

describe('content quota', function () {
    it('counts the user\'s quotes, authors and categories together, and nobody else\'s', function () {
        $user = User::factory()->create();
        ownContent($user, authors: 2, categories: 3, quotes: 4);
        ownContent(User::factory()->create(), authors: 1, quotes: 1);

        expect($user->ownedContentCount())->toBe(9);
    });

    it('has not reached the quota at 999 records', function () {
        $user = User::factory()->create();
        ownContent($user, authors: 250, categories: 150, quotes: 599);

        expect($user->hasReachedContentQuota())->toBeFalse();
    });

    it('has reached the quota at 1000 records, however they are split', function () {
        $user = User::factory()->create();
        ownContent($user, authors: 250, categories: 150, quotes: 600);

        expect($user->ownedContentCount())->toBe(User::CONTENT_QUOTA)
            ->and($user->hasReachedContentQuota())->toBeTrue();
    });
});
