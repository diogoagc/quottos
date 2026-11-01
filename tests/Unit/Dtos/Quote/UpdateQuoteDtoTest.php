<?php

use App\Dtos\Quote\UpdateQuoteDto;

it('casts the author and category ids to integers', function () {
    $dto = UpdateQuoteDto::fromArray(['author_id' => '3', 'categories' => ['1', '2']]);

    expect($dto->authorId)->toBe(3);
    expect($dto->categories)->toBe([1, 2]);
});

it('keeps the categories null when they were not sent', function () {
    $dto = UpdateQuoteDto::fromArray(['content' => 'To be.']);

    expect($dto->categories)->toBeNull();
});

it('keeps an empty category list apart from a missing one', function () {
    $dto = UpdateQuoteDto::fromArray(['categories' => []]);

    expect($dto->categories)->toBe([]);
});

it('only persists the fields that were sent, without the categories', function () {
    $dto = UpdateQuoteDto::fromArray(['content' => 'To be.', 'categories' => [1]]);

    expect($dto->toArray())->toBe(['content' => 'To be.']);
});
