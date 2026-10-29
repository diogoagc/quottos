<?php

namespace App\Dtos\Quote;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class UpdateQuoteDto implements Arrayable
{
    /**
     * A null property means the field wasn't sent. The rules don't accept null,
     * so it never means "empty".
     *
     * @param  list<int>|null  $categories  category ids:
     *                                      - null  → not sent, keep the existing categories
     *                                      - []    → remove all categories
     *                                      - [ids] → sync to these categories
     */
    public function __construct(
        public ?string $content = null,
        public ?int $authorId = null,
        public ?array $categories = null,
    ) {}

    /**
     * Build the DTO from validated input. Missing keys become null.
     *
     * Categories use array_key_exists() so that a sent [] (remove all) stays apart from a missing key (keep all).
     *
     * @param  array{content?: string, author_id?: int|string, categories?: array<int|string>}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            content: $data['content'] ?? null,
            authorId: isset($data['author_id']) ? (int) $data['author_id'] : null,
            categories: array_key_exists('categories', $data)
                ? array_map(intval(...), array_values($data['categories']))
                : null,
        );
    }

    /**
     * Columns to persist. Fields that weren't sent are left out, so they keep their current value.
     * Categories are synced separately, so they're left out too.
     *
     * @return array{content?: string, author_id?: int}
     */
    public function toArray(): array
    {
        return array_filter([
            'content' => $this->content,
            'author_id' => $this->authorId,
        ], fn (mixed $value): bool => $value !== null);
    }
}
