<?php

namespace App\Dtos\Quote;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class StoreQuoteDto implements Arrayable
{
    /**
     * @param  list<int>  $categories  category ids; [] when the field was missing, null or empty
     */
    public function __construct(
        public string $content,
        public int $authorId,
        public array $categories = [],
    ) {}

    /**
     * Build the DTO from validated input.
     *
     * Categories are always a list here, because a new quote has none to keep.
     *
     * @param  array{content: string, author_id: int|string, categories?: array<int|string>|null}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            content: $data['content'],
            authorId: (int) $data['author_id'],
            categories: array_map(intval(...), array_values($data['categories'] ?? [])),
        );
    }

    /**
     * Columns to persist. Categories are synced separately, so they're left out.
     *
     * @return array{content: string, author_id: int}
     */
    public function toArray(): array
    {
        return [
            'content' => $this->content,
            'author_id' => $this->authorId,
        ];
    }
}
