<?php

use App\Dtos\Quote\StoreQuoteDto;
use Illuminate\Support\Str;

it('keeps the author id and lists the category ids', function () {
    $authorId = (string) Str::uuid7();
    $categoryIds = [(string) Str::uuid7(), (string) Str::uuid7()];

    $dto = StoreQuoteDto::fromArray([
        'content' => 'To be, or not to be.',
        'author_id' => $authorId,
        'categories' => [3 => $categoryIds[0], 7 => $categoryIds[1]],
    ]);

    expect($dto->authorId)->toBe($authorId);
    expect($dto->categories)->toBe($categoryIds);
});

it('has no categories when they are missing or null', function (array $data) {
    $dto = StoreQuoteDto::fromArray(['content' => 'To be.', 'author_id' => (string) Str::uuid7(), ...$data]);

    expect($dto->categories)->toBe([]);
})->with([
    'missing' => [[]],
    'null' => [['categories' => null]],
]);

it('leaves the categories out of the columns to persist', function () {
    $authorId = (string) Str::uuid7();

    $dto = StoreQuoteDto::fromArray(['content' => 'To be.', 'author_id' => $authorId, 'categories' => [(string) Str::uuid7()]]);

    expect($dto->toArray())->toBe(['content' => 'To be.', 'author_id' => $authorId]);
});
