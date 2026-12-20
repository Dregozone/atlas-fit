<?php

namespace Database\Factories;

use App\Models\Programme;
use App\Models\Workout;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Workout>
 */
class WorkoutFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'programme_id' => Programme::factory(),
            'session' => 'Chest',
            'exercise_no' => 1,
            'equipment' => fake()->unique()->words(2, true),
            'weight_1rm' => 0,
        ];
    }
}
