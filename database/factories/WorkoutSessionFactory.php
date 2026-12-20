<?php

namespace Database\Factories;

use App\Models\Programme;
use App\Models\WorkoutSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkoutSession>
 */
class WorkoutSessionFactory extends Factory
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
            'session' => 'a',
            'primary_muscle_group' => 'Chest',
            'secondary_muscle_group' => 'Back',
        ];
    }
}
