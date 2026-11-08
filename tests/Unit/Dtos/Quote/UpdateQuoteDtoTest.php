<?php

use App\Dtos\Quote\UpdateQuoteDto;
use Illuminate\Support\Str;

it('keeps the author id and lists the category ids', function () {
    $authorId = (string) Str::uuid7();
    $categoryIds = [(string) Str::uuid7(), (string) Str::uuid7()];

    $dto = UpdateQuoteDto::fromArray(['author_id' => $authorId, 'categories' => [3 => $categoryIds[0], 7 => $categoryIds[1]]]);

    expect($dto->authorId)->toBe($authorId);
    expect($dto->categories)->toBe($categoryIds);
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
    $dto = UpdateQuoteDto::fromArray(['content' => 'To be.', 'categories' => [(string) Str::uuid7()]]);

    expect($dto->toArray())->toBe(['content' => 'To be.']);
});
