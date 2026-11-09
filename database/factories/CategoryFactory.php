<?php

namespace Database\Factories;

use App\Enums\ModerationStatus;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

#[UseModel(Category::class)]
class CategoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'created_by' => User::factory(),
        ];
    }

    /**
     * Indicate that an admin approved the category.
     */
    public function approved(?User $moderator = null): static
    {
        return $this->state(fn (): array => [
            'status' => ModerationStatus::Approved,
            'moderated_by' => $moderator?->id ?? User::factory()->admin(),
            'moderated_at' => now(),
        ]);
    }

    /**
     * Indicate that an admin rejected the category, with an optional reason.
     */
    public function rejected(?User $moderator = null, ?string $reason = null): static
    {
        return $this->state(fn (): array => [
            'status' => ModerationStatus::Rejected,
            'moderated_by' => $moderator?->id ?? User::factory()->admin(),
            'moderated_at' => now(),
            'rejection_reason' => $reason,
        ]);
    }
}
