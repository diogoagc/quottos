<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Database\Seeder;

class QuoteSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $validator = User::query()->first() ?? User::factory()->create();

        if (Category::query()->count() < 5) {
            Category::factory()->count(5)->create();
        }

        Quote::factory()
            ->count(8)
            ->create();

        Quote::factory()
            ->count(7)
            ->withCategories()
            ->create();

        Quote::factory()
            ->count(7)
            ->validated($validator)
            ->create();

        Quote::factory()
            ->count(8)
            ->validated($validator)
            ->withCategories()
            ->create();
    }
}
