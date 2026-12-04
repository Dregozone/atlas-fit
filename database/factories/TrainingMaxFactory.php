<?php

namespace Database\Factories;

use App\Models\TrainingMax;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrainingMax>
 */
class TrainingMaxFactory extends Factory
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
            'equipment' => fake()->randomElement(['(Ben.) Overhead press', '(Ben.) Bench press', '(Ben.) Squat', '(Ben.) Deadlift']),
            'one_rep_max_lbs' => fake()->numberBetween(60, 400),
            'source' => TrainingMax::SOURCE_MANUAL,
        ];
    }

    /**
     * Indicate that the max was estimated from a logged set.
     */
    public function estimated(): static
    {
        return $this->state(fn (array $attributes) => [
            'source' => TrainingMax::SOURCE_ESTIMATED,
        ]);
    }
}
