<?php

use App\Dtos\Author\UpdateAuthorDto;

it('persists the name when it was sent', function () {
    $dto = UpdateAuthorDto::fromArray(['name' => 'Albert Einstein']);

    expect($dto->toArray())->toBe(['name' => 'Albert Einstein']);
});

it('persists nothing when the name was not sent', function () {
    $dto = UpdateAuthorDto::fromArray([]);

    expect($dto->name)->toBeNull();
    expect($dto->toArray())->toBe([]);
});
