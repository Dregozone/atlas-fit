<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Achievements a beginner can earn in their first weeks: lighter lift tiers,
     * training consistency and body weight goals.
     *
     * @return list<array{type: string, name: string, img: string|null, details: string, satisfied_by_item: string, satisfied_by_amount: float}>
     */
    private function achievements(): array
    {
        return [
            ['type' => 'lift_max', 'name' => 'Overhead press 65lb', 'img' => 'overheadPress.jpg', 'details' => 'Lift 29kg/65lb', 'satisfied_by_item' => '(Ben.) Overhead press', 'satisfied_by_amount' => 65.0],
            ['type' => 'lift_max', 'name' => 'Overhead press 95lb', 'img' => 'overheadPress.jpg', 'details' => 'Lift 43kg/95lb', 'satisfied_by_item' => '(Ben.) Overhead press', 'satisfied_by_amount' => 95.0],
            ['type' => 'lift_max', 'name' => 'Bench press 95lb', 'img' => 'benchPress.jpg', 'details' => 'Lift 43kg/95lb', 'satisfied_by_item' => '(Ben.) Bench press', 'satisfied_by_amount' => 95.0],
            ['type' => 'lift_max', 'name' => 'Squat 95lb', 'img' => 'squat.jpg', 'details' => 'Lift 43kg/95lb', 'satisfied_by_item' => '(Ben.) Squat', 'satisfied_by_amount' => 95.0],
            ['type' => 'lift_max', 'name' => 'Deadlift 185lb', 'img' => 'deadlift.jpg', 'details' => 'Lift 84kg/185lb', 'satisfied_by_item' => '(Ben.) Deadlift', 'satisfied_by_amount' => 185.0],
            ['type' => 'workout_count', 'name' => 'First workout', 'img' => null, 'details' => 'Log your first workout', 'satisfied_by_item' => 'training_days', 'satisfied_by_amount' => 1.0],
            ['type' => 'workout_count', 'name' => '10 sessions', 'img' => null, 'details' => 'Train on 10 different days', 'satisfied_by_item' => 'training_days', 'satisfied_by_amount' => 10.0],
            ['type' => 'workout_count', 'name' => '50 sessions', 'img' => null, 'details' => 'Train on 50 different days', 'satisfied_by_item' => 'training_days', 'satisfied_by_amount' => 50.0],
            ['type' => 'workout_count', 'name' => '100 sessions', 'img' => null, 'details' => 'Train on 100 different days', 'satisfied_by_item' => 'training_days', 'satisfied_by_amount' => 100.0],
            ['type' => 'streak_weeks', 'name' => '4-week streak', 'img' => null, 'details' => 'Train at least 3 days a week, 4 weeks in a row', 'satisfied_by_item' => 'weeks_with_3_sessions', 'satisfied_by_amount' => 4.0],
            ['type' => 'weight_goal', 'name' => 'First weigh-in', 'img' => null, 'details' => 'Log your first weigh-in', 'satisfied_by_item' => 'first_weigh_in', 'satisfied_by_amount' => 1.0],
            ['type' => 'weight_goal', 'name' => 'Milestone reached', 'img' => null, 'details' => 'Reach your milestone goal weight', 'satisfied_by_item' => 'milestone_goal', 'satisfied_by_amount' => 1.0],
            ['type' => 'weight_goal', 'name' => 'End goal reached', 'img' => null, 'details' => 'Reach your end goal weight', 'satisfied_by_item' => 'end_goal', 'satisfied_by_amount' => 1.0],
        ];
    }

    public function up(): void
    {
        foreach ($this->achievements() as $achievement) {
            DB::table('achievements')->where('name', $achievement['name'])->exists()
                || DB::table('achievements')->insert([...$achievement, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('achievements')->whereIn('name', array_column($this->achievements(), 'name'))->delete();
    }
};
