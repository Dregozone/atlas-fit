<?php

namespace Database\Factories;

use App\Models\MealItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MealItem>
 */
class MealItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'name' => fake()->unique()->words(2, true),
            'carbs' => fake()->numberBetween(0, 60),
            'protein' => fake()->numberBetween(0, 40),
            'fat' => fake()->numberBetween(0, 25),
            'calories' => fake()->numberBetween(50, 600),
            'is_active' => true,
        ];
    }
}
