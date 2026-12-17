<?php

namespace Database\Factories;

use App\Models\Consumed;
use App\Models\MealItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Consumed>
 */
class ConsumedFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'meal_item_id' => MealItem::factory(),
            'quantity' => 1,
        ];
    }
}
