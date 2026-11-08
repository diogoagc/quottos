<?php

use App\Dtos\User\UpdateUserDto;

it('persists the name and email, without the admin flag', function () {
    $dto = UpdateUserDto::fromArray(['name' => 'Ada Lovelace', 'email' => 'ada@lovelace.test', 'is_admin' => true]);

    expect($dto->toArray())->toBe(['name' => 'Ada Lovelace', 'email' => 'ada@lovelace.test']);
});

it('persists nothing and keeps the role when no field was sent', function () {
    $dto = UpdateUserDto::fromArray([]);

    expect($dto->isAdmin)->toBeNull();
    expect($dto->toArray())->toBe([]);
});

it('casts every value the boolean rule accepts to a bool', function (bool|int|string $value, bool $isAdmin) {
    $dto = UpdateUserDto::fromArray(['is_admin' => $value]);

    expect($dto->isAdmin)->toBe($isAdmin);
})->with([
    'true' => [true, true],
    'false' => [false, false],
    '1' => [1, true],
    '0' => [0, false],
    '"1"' => ['1', true],
    '"0"' => ['0', false],
]);
