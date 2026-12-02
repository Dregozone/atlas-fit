<?php

namespace App\Services;

use App\Models\CompletedWorkout;
use App\Models\Rotation;
use App\Models\TrainingMax;
use App\Models\User;
use App\Models\Workout;
use Illuminate\Support\Collection;

/**
 * One user's training maxes: reading them, raising them from logged sets, working out the
 * weight to lift, and their best estimated one-rep max for the benchmark lifts.
 */
class TrainingMaxes
{
    /**
     * Display name => equipment name as stored against workouts and logged sets.
     */
    public const BENCHMARK_LIFTS = [
        'Overhead press' => '(Ben.) Overhead press',
        'Bench press' => '(Ben.) Bench press',
        'Squat' => '(Ben.) Squat',
        'Deadlift' => '(Ben.) Deadlift',
    ];

    /** @var Collection<string, TrainingMax>|null */
    private ?Collection $maxes = null;

    public function __construct(public User $user) {}

    /**
     * The user's maxes keyed by equipment.
     *
     * @return Collection<string, TrainingMax>
     */
    public function all(): Collection
    {
        return $this->maxes ??= $this->user->trainingMaxes()->get()->keyBy('equipment');
    }

    public function maxFor(string $equipment): ?TrainingMax
    {
        return $this->all()->get($equipment);
    }

    /**
     * Whether the exercise is lifted with a load worked out from a percentage of 1RM. Exercises the
     * programme gives no 1RM figure (bodyweight moves such as planks and press ups) are not.
     */
    public function isLoaded(Workout $workout): bool
    {
        return (float) $workout->weight_1rm > 0;
    }

    /**
     * The weight to lift this session: the user's 1RM × the rotation's percentage, rounded down to
     * 5 lbs. Null when the exercise isn't loaded, there is no rotation or the user has no max yet.
     */
    public function targetWeightFor(Workout $workout, ?Rotation $rotation): ?float
    {
        $max = $this->maxFor($workout->equipment);

        if (! $max || ! $rotation || ! $this->isLoaded($workout)) {
            return null;
        }

        return OneRepMax::targetWeight($max->one_rep_max_lbs, (float) $rotation->weight_percent);
    }

    /**
     * Raises the stored max when a logged set implies a higher estimate. Never lowers a max.
     * Returns the raised max, or null when it was not raised.
     */
    public function recordSet(string $equipment, float $weight, int $reps): ?TrainingMax
    {
        if ($weight <= 0) {
            return null;
        }

        $estimate = OneRepMax::estimate($weight, $reps);
        $current = $this->maxFor($equipment);

        if ($current && $current->one_rep_max_lbs >= $estimate) {
            return null;
        }

        $max = $this->user->trainingMaxes()->updateOrCreate(
            ['equipment' => $equipment],
            ['one_rep_max_lbs' => $estimate, 'source' => TrainingMax::SOURCE_ESTIMATED],
        );

        $this->maxes = null;

        return $max;
    }

    /**
     * Sets a max entered by the user, or removes it when left blank.
     */
    public function setManual(string $equipment, ?float $oneRepMaxLbs): void
    {
        if ($oneRepMaxLbs === null) {
            $this->user->trainingMaxes()->where('equipment', $equipment)->delete();
        } else {
            $this->user->trainingMaxes()->updateOrCreate(
                ['equipment' => $equipment],
                ['one_rep_max_lbs' => round($oneRepMaxLbs, 2), 'source' => TrainingMax::SOURCE_MANUAL],
            );
        }

        $this->maxes = null;
    }

    /**
     * The best estimated 1RM from the user's logged (not deleted) sets of the given equipment, with the
     * set it came from. Optionally ignores one logged set, for comparing a new set with the previous best.
     *
     * @return array{e1rm: float, weight: float, reps: int}|null
     */
    public function bestEstimateFor(string $equipment, ?int $exceptCompletedWorkoutId = null): ?array
    {
        return $this->bestEstimates([$equipment], $exceptCompletedWorkoutId)->get($equipment);
    }

    /**
     * The four benchmark lifts with the user's best estimated 1RM and the set it came from.
     *
     * @return array<int, array{name: string, e1rm: float|null, lbs: float|null, reps: int|null}>
     */
    public function benchmarkBests(): array
    {
        $bests = $this->bestEstimates(array_values(self::BENCHMARK_LIFTS));

        return array_map(fn (string $name, string $equipment) => [
            'name' => $name,
            'e1rm' => $bests->get($equipment)['e1rm'] ?? null,
            'lbs' => $bests->get($equipment)['weight'] ?? null,
            'reps' => $bests->get($equipment)['reps'] ?? null,
        ], array_keys(self::BENCHMARK_LIFTS), self::BENCHMARK_LIFTS);
    }

    /**
     * @param  array<int, string>  $equipment
     * @return Collection<string, array{e1rm: float, weight: float, reps: int}>
     */
    private function bestEstimates(array $equipment, ?int $exceptCompletedWorkoutId = null): Collection
    {
        return CompletedWorkout::where('user_id', $this->user->id)
            ->where('is_deleted', false)
            ->whereIn('equipment', $equipment)
            ->when($exceptCompletedWorkoutId, fn ($query) => $query->whereKeyNot($exceptCompletedWorkoutId))
            ->where('weight', '>', 0)
            ->get(['equipment', 'weight', 'reps'])
            ->map(fn (CompletedWorkout $set) => [
                'equipment' => $set->equipment,
                'e1rm' => OneRepMax::estimate((float) $set->weight, (int) $set->reps),
                'weight' => (float) $set->weight,
                'reps' => (int) $set->reps,
            ])
            ->sortByDesc('e1rm')
            ->unique('equipment')
            ->mapWithKeys(fn (array $best) => [$best['equipment'] => [
                'e1rm' => $best['e1rm'],
                'weight' => $best['weight'],
                'reps' => $best['reps'],
            ]]);
    }
}
