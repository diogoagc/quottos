<?php

namespace App\Dtos\User;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class UpdateUserDto implements Arrayable
{
    /**
     * A null property means the field wasn't sent. The rules don't accept null,
     * so it never means "empty".
     *
     * @param  bool|null  $isAdmin  admin flag:
     *                              - null  → not sent, keep the current role
     *                              - true  → promote to admin
     *                              - false → demote to a regular user
     */
    public function __construct(
        public ?string $name = null,
        public ?string $email = null,
        public ?bool $isAdmin = null,
    ) {}

    /**
     * Build the DTO from validated input. Missing keys become null.
     *
     * The admin flag arrives as any value the `boolean` rule accepts (true, false, 1, 0, "1", "0"), so it is cast to a bool.
     *
     * @param  array{name?: string, email?: string, is_admin?: bool|int|string}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: $data['name'] ?? null,
            email: $data['email'] ?? null,
            isAdmin: isset($data['is_admin']) ? (bool) $data['is_admin'] : null,
        );
    }

    /**
     * Columns to mass assign. Fields that weren't sent are left out, so they keep their current value.
     * `is_admin` isn't fillable, so it's left out too: the service sets it with forceFill().
     *
     * @return array{name?: string, email?: string}
     */
    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
            'email' => $this->email,
        ], fn (mixed $value): bool => $value !== null);
    }
}
