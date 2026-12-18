<?php

namespace Database\Factories;

use App\Models\CompletedWorkout;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompletedWorkout>
 */
class CompletedWorkoutFactory extends Factory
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
            'equipment' => fake()->randomElement(['(Ben.) Squat', '(Ben.) Bench press', '(Ben.) Deadlift', '(Ben.) Overhead press']),
            'sets' => 3,
            'reps' => 5,
            'weight' => fake()->randomElement([95, 135, 185, 225]),
            'is_deleted' => false,
        ];
    }

    /**
     * Indicate that the workout was soft deleted.
     */
    public function deleted(): static
    {
        return $this->state(fn (array $attributes) => ['is_deleted' => true]);
    }
}
