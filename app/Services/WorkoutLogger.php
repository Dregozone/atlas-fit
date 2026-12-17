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
    public function __construct(private AchievementProgress $achievements) {}

    /**
     * @return array{workout: CompletedWorkout, personal_best: string|null, achievements: list<string>}
     */
    public function log(User $user, string $equipment, int $sets, int $reps, float $weightLbs): array
    {
        $unlockedBefore = $this->achievements->unlockedIds($user);

        $workout = CompletedWorkout::create([
            'user_id' => $user->id,
            'equipment' => $equipment,
            'sets' => $sets,
            'reps' => $reps,
            'weight' => $weightLbs,
            'is_deleted' => false,
        ]);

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
     * Raises the user's training max if the set implies a higher one, and returns a celebration
     * message when the set is a new best estimated 1RM for a benchmark lift.
     */
    private function newPersonalBestMessage(User $user, CompletedWorkout $loggedSet): ?string
    {
        $trainingMaxes = new TrainingMaxes($user);
        $trainingMaxes->recordSet($loggedSet->equipment, (float) $loggedSet->weight, (int) $loggedSet->reps);

        $liftName = array_search($loggedSet->equipment, TrainingMaxes::BENCHMARK_LIFTS, true);

        if ($liftName === false || $loggedSet->weight <= 0) {
            return null;
        }

        $estimate = OneRepMax::estimate((float) $loggedSet->weight, (int) $loggedSet->reps);
        $previousBest = $trainingMaxes->bestEstimateFor($loggedSet->equipment, exceptCompletedWorkoutId: $loggedSet->id);

        if ($previousBest && $previousBest['e1rm'] >= $estimate) {
            return null;
        }

        return 'New PB: '.strtolower($liftName).' e1RM '.$user->weightUnit()->format($estimate, 0).'!';
    }
}
