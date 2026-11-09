<?php

use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use App\Models\User;

it('seeds a regular user and an admin', function () {
    $this->seed();

    expect(User::query()->where('email', 'test@example.com')->sole()->isAdmin())->toBeFalse();
    expect(User::query()->where('email', 'admin@example.com')->sole()->isAdmin())->toBeTrue();
});

it('seeds authors, categories and quotes', function () {
    $this->seed();

    expect(Author::query()->exists())->toBeTrue();
    expect(Category::query()->exists())->toBeTrue();
    expect(Quote::query()->exists())->toBeTrue();
});

it('seeds published quotes, so a guest gets a random quote', function () {
    $this->seed();

    expect(Quote::query()->published()->count())->toBe(15);
    expect(Quote::query()->published()->has('categories')->exists())->toBeTrue();
});
