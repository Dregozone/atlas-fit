<?php

namespace Database\Factories;

use App\Models\BodyWeightGoal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BodyWeightGoal>
 */
class BodyWeightGoalFactory extends Factory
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
            'start_weight' => 200,
            'end_goal_weight' => 170,
            'milestone_goal_weight' => 190,
            'milestone_date' => now()->addMonths(3)->toDateString(),
        ];
    }
}
