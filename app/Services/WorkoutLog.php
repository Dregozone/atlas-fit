<?php

namespace App\Services;

use App\Models\CompletedWorkout;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Logging and correcting a workout entry, either as one line (sets × reps × weight) or set by set.
 * Weights given to it are in lbs.
 */
class WorkoutLog
{
    /** Heaviest weight that can be logged, in lbs. */
    public const MAX_WEIGHT_LBS = 2000;

    /** Most sets that can be logged individually for one entry. */
    public const MAX_INDIVIDUAL_SETS = 20;

    /**
     * Validation rules for the workout form, with weights in the user's unit.
     *
     * @return array<string, string|array<int, string>>
     */
    public static function rules(WeightUnit $unit, bool $logsIndividualSets): array
    {
        $weightRule = 'required|numeric|min:0|max:'.$unit->fromLbs(self::MAX_WEIGHT_LBS);

        $rules = [
            'equipment' => 'required|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'rpe' => 'nullable|integer|min:1|max:10',
        ];

        if ($logsIndividualSets) {
            return $rules + [
                'setRows' => 'required|array|min:1|max:'.self::MAX_INDIVIDUAL_SETS,
                'setRows.*.reps' => 'required|integer|min:1|max:100',
                'setRows.*.weight' => $weightRule,
            ];
        }

        return $rules + [
            'sets' => 'required|integer|min:1|max:100',
            'reps' => 'required|integer|min:1|max:100',
            'weight' => $weightRule,
        ];
    }

    /**
     * Friendlier names for the per-set fields in validation messages.
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'setRows.*.reps' => 'reps',
            'setRows.*.weight' => 'weight',
            'rpe' => 'RPE',
        ];
    }

    /**
     * Creates a logged workout, or replaces the details of an existing one.
     *
     * @param  array{equipment: string, sets?: int, reps?: int, weight?: float, notes?: string|null, rpe?: int|null, set_rows?: list<array{reps: int, weight: float}>|null}  $entry
     */
    public function save(User $user, array $entry, ?CompletedWorkout $workout = null): CompletedWorkout
    {
        $setRows = array_values($entry['set_rows'] ?? []);
        $summary = $setRows === []
            ? ['sets' => (int) $entry['sets'], 'reps' => (int) $entry['reps'], 'weight' => (float) $entry['weight']]
            : $this->summaryOf($setRows);

        return DB::transaction(function () use ($user, $entry, $setRows, $summary, $workout): CompletedWorkout {
            $attributes = [
                'equipment' => $entry['equipment'],
                ...$summary,
                'notes' => filled($entry['notes'] ?? null) ? trim($entry['notes']) : null,
                'rpe' => $entry['rpe'] ?? null,
            ];

            if ($workout) {
                $workout->update($attributes);
                $workout->completedSets()->delete();
            } else {
                $workout = CompletedWorkout::create(['user_id' => $user->id, 'is_deleted' => false, ...$attributes]);
            }

            foreach ($setRows as $index => $set) {
                $workout->completedSets()->create([
                    'set_no' => $index + 1,
                    'reps' => (int) $set['reps'],
                    'weight' => round((float) $set['weight'], 2),
                ]);
            }

            return $workout->load('completedSets');
        });
    }

    /**
     * The single-line summary of individually logged sets: how many, and the heaviest set
     * (the most reps at that weight).
     *
     * @param  list<array{reps: int, weight: float}>  $setRows
     * @return array{sets: int, reps: int, weight: float}
     */
    private function summaryOf(array $setRows): array
    {
        $heaviest = collect($setRows)
            ->sortBy([['weight', 'desc'], ['reps', 'desc']])
            ->first();

        return [
            'sets' => count($setRows),
            'reps' => (int) $heaviest['reps'],
            'weight' => round((float) $heaviest['weight'], 2),
        ];
    }
}
