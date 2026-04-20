<?php

namespace Database\Factories;

use App\Models\Author;
use App\Models\Category;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

#[UseModel(Quote::class)]
class QuoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content' => fake()->sentence(12),
            'author_id' => Author::factory(),
            'created_by' => User::factory(),
        ];
    }

    public function validated(?User $user = null): static
    {
        return $this->state(function () use ($user) {
            return [
                'validated_by' => $user?->id ?? User::factory(),
                'validated_at' => now(),
            ];
        });
    }

    public function withCategories(?int $count = null): static
    {
        return $this->afterCreating(function (Quote $quote) use ($count) {
            $categoriesCount = $count ?? fake()->numberBetween(1, 3);

            $categoryIds = Category::query()
                ->inRandomOrder()
                ->limit($categoriesCount)
                ->pluck('id');

            if ($categoryIds->isEmpty()) {
                $categoryIds = Category::factory()
                    ->count($categoriesCount)
                    ->create()
                    ->pluck('id');
            }

            $quote->categories()->attach($categoryIds);
        });
    }
}
