<?php

namespace Database\Factories;

use App\Models\Quote;
use App\Models\QuoteServe;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

#[UseModel(QuoteServe::class)]
class QuoteServeFactory extends Factory
{
    /**
     * Define the model's default state: a published quote served to a guest.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quote_id' => Quote::factory()->published(),
            'user_id' => null,
        ];
    }
}
