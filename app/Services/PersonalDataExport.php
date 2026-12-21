<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

/**
 * Everything the app stores about one user, for the "Download my data" export.
 */
class PersonalDataExport
{
    /**
     * The user's data, one list of rows per table, keyed by a readable table name.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function tablesFor(User $user): array
    {
        return [
            'profile' => [[
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'fitness_goal' => $user->fitness_goal,
                'body_weight_lbs' => $user->body_weight_lbs,
                'sex' => $user->sex,
                'height_cm' => $user->height_cm,
                'birth_date' => $user->birth_date?->toDateString(),
                'activity_level' => $user->activity_level,
                'rest_day_targets' => $user->rest_day_targets,
                'weight_unit' => $user->weight_unit,
                'timezone' => $user->timezone,
                'programme_started_on' => $user->programme_started_on?->toDateString(),
                'onboarded_at' => $user->onboarded_at?->toIso8601String(),
                'api_access_enabled' => $user->api_identifier !== null,
                'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
                'last_active_at' => $user->last_active_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
                'updated_at' => $user->updated_at?->toIso8601String(),
            ]],
            'workouts' => $this->rows(
                DB::table('completed_workouts')
                    ->where('user_id', $user->id)
                    ->orderBy('created_at')
                    ->select('id', 'equipment', 'sets', 'reps', 'weight', 'notes', 'rpe', 'is_deleted', 'created_at', 'updated_at')
            ),
            'workout_sets' => $this->rows(
                DB::table('completed_sets')
                    ->join('completed_workouts', 'completed_workouts.id', '=', 'completed_sets.completed_workout_id')
                    ->where('completed_workouts.user_id', $user->id)
                    ->orderBy('completed_sets.completed_workout_id')
                    ->orderBy('completed_sets.set_no')
                    ->select('completed_sets.completed_workout_id as workout_id', 'completed_sets.set_no', 'completed_sets.reps', 'completed_sets.weight')
            ),
            'food_diary' => $this->rows(
                DB::table('consumeds')
                    ->join('meal_items', 'meal_items.id', '=', 'consumeds.meal_item_id')
                    ->where('consumeds.user_id', $user->id)
                    ->orderBy('consumeds.created_at')
                    ->select(
                        'consumeds.id',
                        'meal_items.name as food',
                        'consumeds.quantity',
                        'meal_items.carbs as carbs_per_serving',
                        'meal_items.protein as protein_per_serving',
                        'meal_items.fat as fat_per_serving',
                        'meal_items.calories as calories_per_serving',
                        'consumeds.created_at',
                        'consumeds.updated_at',
                    )
            ),
            'my_foods' => $this->rows(
                DB::table('meal_items')
                    ->where('user_id', $user->id)
                    ->orderBy('id')
                    ->select('id', 'name', 'carbs', 'protein', 'fat', 'calories', 'is_active', 'created_at', 'updated_at')
            ),
            'favourite_foods' => $this->rows(
                DB::table('favourite_meal_items')
                    ->join('meal_items', 'meal_items.id', '=', 'favourite_meal_items.meal_item_id')
                    ->where('favourite_meal_items.user_id', $user->id)
                    ->orderBy('favourite_meal_items.created_at')
                    ->select('meal_items.name as food', 'favourite_meal_items.created_at')
            ),
            'saved_meals' => $this->rows(
                DB::table('saved_meals')
                    ->join('saved_meal_items', 'saved_meal_items.saved_meal_id', '=', 'saved_meals.id')
                    ->join('meal_items', 'meal_items.id', '=', 'saved_meal_items.meal_item_id')
                    ->where('saved_meals.user_id', $user->id)
                    ->orderBy('saved_meals.id')
                    ->select('saved_meals.id as meal_id', 'saved_meals.name as meal', 'meal_items.name as food', 'saved_meal_items.quantity', 'saved_meals.created_at')
            ),
            'weigh_ins' => $this->rows(
                DB::table('body_weights')
                    ->where('user_id', $user->id)
                    ->orderBy('created_at')
                    ->select('id', 'weight_in_lbs', 'created_at', 'updated_at')
            ),
            'body_weight_goal' => $this->rows(
                DB::table('body_weight_goals')
                    ->where('user_id', $user->id)
                    ->select('id', 'start_weight', 'milestone_goal_weight', 'milestone_date', 'end_goal_weight', 'created_at', 'updated_at')
            ),
            'schedule_days' => $this->rows(
                DB::table('user_days')
                    ->where('user_id', $user->id)
                    ->orderBy('id')
                    ->select('id', 'day', 'session', 'created_at', 'updated_at')
            ),
            'excluded_workouts' => $this->rows(
                DB::table('excluded_workouts')
                    ->join('workouts', 'workouts.id', '=', 'excluded_workouts.workout_id')
                    ->where('excluded_workouts.user_id', $user->id)
                    ->orderBy('excluded_workouts.id')
                    ->select('excluded_workouts.id', 'workouts.session', 'workouts.equipment', 'excluded_workouts.created_at')
            ),
            'training_maxes' => $this->rows(
                DB::table('training_maxes')
                    ->where('user_id', $user->id)
                    ->orderBy('equipment')
                    ->select('id', 'equipment', 'one_rep_max_lbs', 'source', 'created_at', 'updated_at')
            ),
            'logins' => $this->rows(
                DB::table('logins')
                    ->where('user_id', $user->id)
                    ->orderBy('created_at')
                    ->select('id', 'created_at')
            ),
            'api_tokens' => $this->rows(
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', $user->getMorphClass())
                    ->where('tokenable_id', $user->id)
                    ->orderBy('id')
                    ->select('id', 'name', 'abilities', 'last_used_at', 'expires_at', 'created_at')
            ),
        ];
    }

    /**
     * Write the export as a ZIP holding data.json and one CSV per table, and return its path.
     */
    public function writeZipFor(User $user): string
    {
        $tables = $this->tablesFor($user);
        $path = tempnam(sys_get_temp_dir(), 'atlas-export-');

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export file.');
        }

        $zip->addFromString('data.json', json_encode([
            'exported_at' => now()->toIso8601String(),
            'weights_are_stored_in' => 'lbs',
            ...$tables,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        foreach ($tables as $name => $rows) {
            $zip->addFromString("{$name}.csv", $this->csv($rows));
        }

        $zip->close();

        return $path;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(Builder $query): array
    {
        return $query->get()->map(fn (object $row): array => (array) $row)->all();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function csv(array $rows): string
    {
        if ($rows === []) {
            return '';
        }

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, array_keys($rows[0]), escape: '');

        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn (mixed $value): mixed => is_bool($value) ? (int) $value : $value, $row), escape: '');
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
