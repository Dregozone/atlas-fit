<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserWorkoutSubstitution;
use App\Models\Workout;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserWorkoutSubstitution>
 */
class UserWorkoutSubstitutionFactory extends Factory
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
            'workout_id' => fn () => Workout::inProgramme()->inRandomOrder()->value('id'),
            'substitute_workout_id' => fn (array $attributes) => Workout::where('is_alternative', true)
                ->where('session', Workout::find($attributes['workout_id'])->session)
                ->value('id'),
        ];
    }
}
