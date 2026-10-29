<?php

namespace Database\Factories;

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

    public function validated(?User $user = null): static
    {
        return $this->state(function () use ($user) {
            return [
                'validated_by' => $user?->id ?? User::factory(),
                'validated_at' => now(),
            ];
        });
    }
}
