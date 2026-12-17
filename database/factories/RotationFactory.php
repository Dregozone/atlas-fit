<?php

namespace Database\Factories;

use App\Models\Programme;
use App\Models\Rotation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rotation>
 */
class RotationFactory extends Factory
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
            'week' => 1,
            'program' => 'Heavy',
            'sets' => 5,
            'reps' => 5,
            'weight_percent' => 80,
        ];
    }
}
