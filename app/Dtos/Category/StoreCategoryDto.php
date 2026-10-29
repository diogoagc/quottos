<?php

namespace App\Dtos\Category;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class StoreCategoryDto implements Arrayable
{
    public function __construct(
        public string $name,
    ) {}

    /**
     * Build the DTO from validated input.
     *
     * @param  array{name: string}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: $data['name'],
        );
    }

    /**
     * Columns to persist.
     *
     * @return array{name: string}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
        ];
    }
}
