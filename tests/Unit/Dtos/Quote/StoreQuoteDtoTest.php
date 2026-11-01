<?php

use App\Dtos\Quote\StoreQuoteDto;

it('casts the author and category ids to integers', function () {
    $dto = StoreQuoteDto::fromArray([
        'content' => 'To be, or not to be.',
        'author_id' => '3',
        'categories' => ['1', '2'],
    ]);

    expect($dto->authorId)->toBe(3);
    expect($dto->categories)->toBe([1, 2]);
});

it('has no categories when they are missing or null', function (array $data) {
    $dto = StoreQuoteDto::fromArray(['content' => 'To be.', 'author_id' => 3, ...$data]);

    expect($dto->categories)->toBe([]);
})->with([
    'missing' => [[]],
    'null' => [['categories' => null]],
]);

it('leaves the categories out of the columns to persist', function () {
    $dto = StoreQuoteDto::fromArray(['content' => 'To be.', 'author_id' => 3, 'categories' => [1]]);

    expect($dto->toArray())->toBe(['content' => 'To be.', 'author_id' => 3]);
});
