<?php

namespace Database\Factories;

use App\Enums\ModerationStatus;
use App\Models\ModerationTransition;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

#[UseModel(ModerationTransition::class)]
class ModerationTransitionFactory extends Factory
{
    /**
     * Define the model's default state: an admin approving a pending quote.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_type' => (new Quote)->getMorphClass(),
            'subject_id' => Quote::factory(),
            'actor_id' => User::factory()->admin(),
            'from_status' => ModerationStatus::Pending,
            'to_status' => ModerationStatus::Approved,
        ];
    }
}
