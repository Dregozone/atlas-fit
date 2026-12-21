<?php

namespace App\Services;

use App\Models\CompletedWorkout;
use App\Models\User;

/**
 * Logs a set for a user, raising their training max from it, and works out what to celebrate:
 * a new benchmark personal best and any achievements the set unlocked.
 */
class WorkoutLogger
{
    public function __construct(private AchievementProgress $achievements, private WorkoutLog $workoutLog) {}

    /**
     * Logs one line (sets × reps × weight); the weight is in lbs.
     *
     * @return array{workout: CompletedWorkout, personal_best: string|null, achievements: list<string>}
     */
    public function log(User $user, string $equipment, int $sets, int $reps, float $weightLbs): array
    {
        return $this->logEntry($user, ['equipment' => $equipment, 'sets' => $sets, 'reps' => $reps, 'weight' => $weightLbs]);
    }

    /**
     * Logs a full entry, either as one line or set by set, with optional notes and RPE (weights in lbs).
     *
     * @param  array{equipment: string, sets?: int, reps?: int, weight?: float, notes?: string|null, rpe?: int|null, set_rows?: list<array{reps: int, weight: float}>|null}  $entry
     * @return array{workout: CompletedWorkout, personal_best: string|null, achievements: list<string>}
     */
    public function logEntry(User $user, array $entry): array
    {
        $unlockedBefore = $this->achievements->unlockedIds($user);

        $workout = $this->workoutLog->save($user, $entry);

        return [
            'workout' => $workout,
            'personal_best' => $this->newPersonalBestMessage($user, $workout),
            'achievements' => $this->achievements->newlyUnlocked($user, $unlockedBefore)
                ->map(fn ($achievement): string => "Achievement unlocked: {$achievement->name}!")
                ->values()
                ->all(),
        ];
    }

    /**
     * The user's most recent (not deleted) set of the given equipment, for pre-filling a form.
     */
    public function lastSetFor(User $user, string $equipment): ?CompletedWorkout
    {
        return CompletedWorkout::where('user_id', $user->id)
            ->where('equipment', $equipment)
            ->active()
            ->latest()
            ->latest('id')
            ->first();
    }

    /**
     * Raises the user's training max if the best set implies a higher one, and returns a celebration
     * message when it is a new best estimated 1RM for a benchmark lift.
     */
    private function newPersonalBestMessage(User $user, CompletedWorkout $loggedSet): ?string
    {
        $bestSet = $loggedSet->bestSet();

        if (! $bestSet) {
            return null;
        }

        $trainingMaxes = new TrainingMaxes($user);
        $trainingMaxes->recordSet($loggedSet->equipment, $bestSet['weight'], $bestSet['reps']);

        $liftName = array_search($loggedSet->equipment, TrainingMaxes::BENCHMARK_LIFTS, true);

        if ($liftName === false) {
            return null;
        }

        $previousBest = $trainingMaxes->bestEstimateFor($loggedSet->equipment, exceptCompletedWorkoutId: $loggedSet->id);

        if ($previousBest && $previousBest['e1rm'] >= $bestSet['e1rm']) {
            return null;
        }

        return 'New PB: '.strtolower($liftName).' e1RM '.$user->weightUnit()->format($bestSet['e1rm'], 0).'!';
    }
}
