<?php

namespace Database\Factories;

use App\Models\AuditLog;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

#[UseModel(AuditLog::class)]
class AuditLogFactory extends Factory
{
    /**
     * Define the model's default state: a user creating a quote.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_id' => User::factory(),
            'event' => 'quote.created',
            'subject_type' => (new Quote)->getMorphClass(),
            'subject_id' => Quote::factory(),
        ];
    }
}
