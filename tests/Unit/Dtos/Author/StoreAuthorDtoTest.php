<?php

use App\Dtos\Author\StoreAuthorDto;

it('persists the name', function () {
    $dto = StoreAuthorDto::fromArray(['name' => 'Albert Einstein']);

    expect($dto->toArray())->toBe(['name' => 'Albert Einstein']);
});
