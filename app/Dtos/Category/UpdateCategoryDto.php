<?php

namespace App\Dtos\Category;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class UpdateCategoryDto implements Arrayable
{
    /**
     * A null property means the field wasn't sent. The rules don't accept null,
     * so it never means "empty".
     */
    public function __construct(
        public ?string $name = null,
    ) {}

    /**
     * Build the DTO from validated input. Missing keys become null.
     *
     * @param  array{name?: string}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: $data['name'] ?? null,
        );
    }

    /**
     * Columns to persist. Fields that weren't sent are left out, so they keep their current value.
     *
     * @return array{name?: string}
     */
    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
        ], fn (mixed $value): bool => $value !== null);
    }
}
