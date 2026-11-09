<?php

namespace Database\Factories;

use App\Models\ApiRequestLog;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

#[UseModel(ApiRequestLog::class)]
class ApiRequestLogFactory extends Factory
{
    /**
     * Define the model's default state: a guest getting a random quote.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'method' => 'GET',
            'route_name' => 'quotes.random',
            'route_pattern' => '/api/v1/quotes/random',
            'status_code' => 200,
            'duration_ms' => fake()->numberBetween(1, 200),
        ];
    }
}
