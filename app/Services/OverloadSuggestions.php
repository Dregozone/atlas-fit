<?php

namespace App\Services;

use App\Models\CompletedWorkout;
use App\Models\Rotation;
use App\Models\TrainingMax;
use App\Models\User;
use App\Models\Workout;
use Illuminate\Support\Collection;

/**
 * Progressive overload advice from the user's last sessions of an exercise, compared with the
 * programme's planned reps for the week each session was in:
 * - every set hit the planned reps (and RPE was 8 or less, if given): add the next increment;
 * - reps were missed in the last two sessions: deload to 90%.
 * Suggestions are advice only; the training max changes when the user accepts one.
 */
class OverloadSuggestions
{
    public const TYPE_INCREASE = 'increase';

    public const TYPE_DELOAD = 'deload';

    /** Highest RPE that still counts as room to add weight. */
    public const MAX_RPE_FOR_INCREASE = 8;

    public const DELOAD_PERCENT = 90;

    /** Muscle groups whose exercises take the bigger, lower-body increment. */
    public const LOWER_BODY_MUSCLE_GROUPS = ['Legs'];

    /** Increments in the user's unit: [lower body, upper body]. */
    public const INCREMENTS = [
        WeightUnit::LBS => [5, 2.5],
        WeightUnit::KG => [2.5, 1.25],
    ];

    private UserSchedule $schedule;

    private UserClock $clock;

    public function __construct(public User $user)
    {
        $this->schedule = new UserSchedule($user);
        $this->clock = new UserClock($user);
    }

    /**
     * The suggestion for an exercise, or null when there is no history, nothing to add or it was already accepted.
     *
     * @return array{type: string, equipment: string, based_on_id: int, last_weight: float, suggested_weight: float, sets: int, reps: int, message: string}|null
     */
    public function for(Workout $workout): ?array
    {
        $sessions = $this->lastSessions($workout->equipment);
        $last = $sessions->first();

        if (! $last || $last['weight'] <= 0 || $last['planned_reps'] === null) {
            return null;
        }

        if ($this->alreadyAccepted($workout->equipment, $last['based_on_id'])) {
            return null;
        }

        $unit = $this->user->weightUnit();
        $increment = $this->incrementFor($workout);

        if ($last['hit_all_reps'] && ($last['rpe'] === null || $last['rpe'] <= self::MAX_RPE_FOR_INCREASE)) {
            $suggested = $last['weight'] + $increment;

            return $this->suggestion(self::TYPE_INCREASE, $workout, $last, $suggested,
                'Last time you hit '.$last['sets'].'×'.$last['planned_reps'].' at '.$unit->format($last['weight']).' — try '.$unit->format($suggested).'.');
        }

        $previous = $sessions->get(1);

        if (! $last['hit_all_reps'] && $previous && ! $previous['hit_all_reps']) {
            $suggested = floor(round($last['weight'] * self::DELOAD_PERCENT / 100 / $increment, 6)) * $increment;

            return $this->suggestion(self::TYPE_DELOAD, $workout, $last, $suggested,
                'Missed reps two sessions running — deload to '.$unit->format($suggested).' and build back up.');
        }

        return null;
    }

    /**
     * The weight to add next time, in lbs: 5 lbs (2.5 kg) for lower body, 2.5 lbs (1.25 kg) for upper body.
     */
    public function incrementFor(Workout $workout): float
    {
        $unit = $this->user->weightUnit();
        [$lowerBody, $upperBody] = self::INCREMENTS[$unit->unit] ?? self::INCREMENTS[WeightUnit::LBS];

        return $unit->toLbs(in_array($workout->session, self::LOWER_BODY_MUSCLE_GROUPS, true) ? $lowerBody : $upperBody);
    }

    /**
     * Applies a suggestion to the training max for this week's rotation: an increase raises the max by
     * the increment at this week's percentage; a deload lowers it to 90%. Returns null when there is
     * nothing to apply.
     */
    public function accept(Workout $workout, ?Rotation $rotation): ?TrainingMax
    {
        $suggestion = $this->for($workout);

        if (! $suggestion || ! $rotation || (float) $rotation->weight_percent <= 0) {
            return null;
        }

        $fraction = (float) $rotation->weight_percent / 100;
        $current = $this->user->trainingMaxes()->where('equipment', $workout->equipment)->first();

        $oneRepMax = match (true) {
            $suggestion['type'] === self::TYPE_DELOAD && $current => $current->one_rep_max_lbs * self::DELOAD_PERCENT / 100,
            $suggestion['type'] === self::TYPE_INCREASE && $current => $current->one_rep_max_lbs + ($suggestion['suggested_weight'] - $suggestion['last_weight']) / $fraction,
            default => $suggestion['suggested_weight'] / $fraction,
        };

        return $this->user->trainingMaxes()->updateOrCreate(
            ['equipment' => $workout->equipment],
            [
                'one_rep_max_lbs' => round($oneRepMax, 2),
                'source' => TrainingMax::SOURCE_MANUAL,
                'suggestion_based_on_id' => $suggestion['based_on_id'],
            ],
        );
    }

    /**
     * The user's most recent sessions of an exercise (one per local day, newest first), each with its
     * heaviest weight and whether every set reached the reps planned for that week.
     *
     * @return Collection<int, array{based_on_id: int, weight: float, sets: int, planned_reps: int|null, hit_all_reps: bool, rpe: int|null}>
     */
    private function lastSessions(string $equipment): Collection
    {
        return CompletedWorkout::where('user_id', $this->user->id)
            ->where('is_deleted', false)
            ->where('equipment', $equipment)
            ->with('completedSets')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->groupBy(fn (CompletedWorkout $workout) => $this->clock->local($workout->created_at)->toDateString())
            ->take(2)
            ->map(function (Collection $workouts, string $date) {
                $sets = $workouts->flatMap(fn (CompletedWorkout $workout) => $workout->setsBreakdown());
                $plannedReps = $this->schedule->rotationFor($this->clock->local($workouts->first()->created_at))?->reps;

                return [
                    'based_on_id' => (int) $workouts->first()->id,
                    'weight' => (float) $sets->max('weight'),
                    'sets' => $sets->count(),
                    'planned_reps' => $plannedReps !== null ? (int) $plannedReps : null,
                    'hit_all_reps' => $plannedReps !== null && $sets->every(fn (array $set) => $set['reps'] >= (int) $plannedReps),
                    'rpe' => $workouts->max('rpe'),
                ];
            })
            ->values();
    }

    private function alreadyAccepted(string $equipment, int $basedOnId): bool
    {
        return $this->user->trainingMaxes()
            ->where('equipment', $equipment)
            ->where('suggestion_based_on_id', $basedOnId)
            ->exists();
    }

    /**
     * @param  array{based_on_id: int, weight: float, sets: int, planned_reps: int|null}  $last
     * @return array{type: string, equipment: string, based_on_id: int, last_weight: float, suggested_weight: float, sets: int, reps: int, message: string}
     */
    private function suggestion(string $type, Workout $workout, array $last, float $suggested, string $message): array
    {
        return [
            'type' => $type,
            'equipment' => $workout->equipment,
            'based_on_id' => $last['based_on_id'],
            'last_weight' => $last['weight'],
            'suggested_weight' => round($suggested, 2),
            'sets' => $last['sets'],
            'reps' => (int) $last['planned_reps'],
            'message' => $message,
        ];
    }
}
