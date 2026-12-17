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
            'equipment' => 'Leg press',
            'sets' => 3,
            'reps' => 10,
            'weight' => 100,
            'is_deleted' => false,
        ];
    }
}
