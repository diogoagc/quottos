<?php

use App\Dtos\Category\UpdateCategoryDto;

it('persists the name when it was sent', function () {
    $dto = UpdateCategoryDto::fromArray(['name' => 'Science Fiction']);

    expect($dto->toArray())->toBe(['name' => 'Science Fiction']);
});

it('persists nothing when the name was not sent', function () {
    $dto = UpdateCategoryDto::fromArray([]);

    expect($dto->name)->toBeNull();
    expect($dto->toArray())->toBe([]);
});
