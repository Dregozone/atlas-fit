<?php

namespace App\Services;

use App\Models\CompletedWorkout;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The heaviest weight a user has logged for each exercise, ignoring deleted sets.
 */
class PersonalBests
{
    /**
     * Display name => equipment name as stored against logged workouts.
     */
    public const BENCHMARK_LIFTS = [
        'Overhead press' => '(Ben.) Overhead press',
        'Bench press' => '(Ben.) Bench press',
        'Squat' => '(Ben.) Squat',
        'Deadlift' => '(Ben.) Deadlift',
    ];

    /**
     * The heaviest weight logged per equipment, optionally limited to some equipment.
     *
     * @param  array<int, string>|null  $equipment
     * @return Collection<string, float>
     */
    public function maxWeights(User $user, ?array $equipment = null): Collection
    {
        return CompletedWorkout::where('user_id', $user->id)
            ->where('is_deleted', false)
            ->when($equipment !== null, fn ($query) => $query->whereIn('equipment', $equipment))
            ->selectRaw('MAX(weight) AS pb, equipment')
            ->groupBy('equipment')
            ->pluck('pb', 'equipment')
            ->map(fn ($weight) => (float) $weight);
    }

    /**
     * The four benchmark lifts with the user's best for each (null when not logged yet).
     *
     * @return array<int, array{name: string, lbs: float|null}>
     */
    public function benchmarksFor(User $user): array
    {
        $bests = $this->maxWeights($user, array_values(self::BENCHMARK_LIFTS));

        return array_map(fn (string $name, string $equipment) => [
            'name' => $name,
            'lbs' => $bests[$equipment] ?? null,
        ], array_keys(self::BENCHMARK_LIFTS), self::BENCHMARK_LIFTS);
    }
}
