<?php

use App\Dtos\Category\StoreCategoryDto;

it('persists the name', function () {
    $dto = StoreCategoryDto::fromArray(['name' => 'Science Fiction']);

    expect($dto->toArray())->toBe(['name' => 'Science Fiction']);
});
