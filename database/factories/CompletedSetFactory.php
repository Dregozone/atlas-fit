<?php

namespace Database\Factories;

use App\Models\CompletedSet;
use App\Models\CompletedWorkout;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompletedSet>
 */
class CompletedSetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'completed_workout_id' => CompletedWorkout::factory(),
            'set_no' => 1,
            'reps' => fake()->numberBetween(3, 12),
            'weight' => fake()->randomElement([95, 135, 185, 225]),
        ];
    }
}
