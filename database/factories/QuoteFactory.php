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
     * The author belongs to the quote's creator, because a quote may only use its creator's authors.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content' => fake()->sentence(12),
            'created_by' => User::factory(),
            'author_id' => fn (array $attributes): AuthorFactory => Author::factory()->state([
                'created_by' => $attributes['created_by'],
            ]),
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

    /**
     * Attach categories of the quote's creator, creating them when the creator has none.
     */
    public function withCategories(?int $count = null): static
    {
        return $this->afterCreating(function (Quote $quote) use ($count) {
            $categoriesCount = $count ?? fake()->numberBetween(1, 3);

            $categoryIds = Category::query()
                ->where('created_by', $quote->created_by)
                ->inRandomOrder()
                ->limit($categoriesCount)
                ->pluck('id');

            if ($categoryIds->isEmpty()) {
                $categoryIds = Category::factory()
                    ->count($categoriesCount)
                    ->create(['created_by' => $quote->created_by])
                    ->pluck('id');
            }

            $quote->categories()->attach($categoryIds);
        });
    }
}
