<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Two programmes besides Atlas Classic, built from exercises already in the library so logged
     * sets, training maxes and benchmarks keep matching on equipment. Admins can adjust them later.
     *
     * @var list<array{programme: array<string, mixed>, rotations: list<array{0: int, 1: string, 2: int, 3: int, 4: int}>, days: array<string, string>, sessions: array<string, array{0: string, 1: string}>, groups: array<string, list<string>>}>
     */
    private const PROGRAMMES = [
        [
            'programme' => [
                'name' => 'Beginner full body',
                'slug' => 'beginner-full-body',
                'description' => 'Three full-body sessions a week (Monday, Wednesday, Friday): one or two big lifts each day plus a couple of supporting exercises. A gentle rotation to learn the lifts and build a base.',
                'level' => 'Beginner',
                'days_per_week' => 3,
            ],
            // week, name, sets, reps, % of 1RM
            'rotations' => [
                [1, 'Foundation', 3, 8, 60],
                [2, 'Build', 3, 6, 70],
                [3, 'Strength', 3, 5, 75],
            ],
            'days' => ['Monday' => 'a', 'Wednesday' => 'b', 'Friday' => 'c'],
            'sessions' => [
                'a' => ['Lower body A', 'Upper body A'],
                'b' => ['Lower body B', 'Upper body B'],
                'c' => ['Lower body C', 'Upper body C'],
            ],
            'groups' => [
                'Lower body A' => ['(Ben.) Squat'],
                'Upper body A' => ['(Ben.) Bench press', 'Seated row', 'Plank'],
                'Lower body B' => ['(Ben.) Deadlift'],
                'Upper body B' => ['(Ben.) Overhead press', 'Lat pull down', 'Leg raises'],
                'Lower body C' => ['(Ben.) Squat', 'Leg press'],
                'Upper body C' => ['(Ben.) Bench press', 'Dumbbell row', 'Bicep curls'],
            ],
        ],
        [
            'programme' => [
                'name' => 'Upper/Lower',
                'slug' => 'upper-lower',
                'description' => 'Four sessions a week alternating upper body (push and pull) and lower body (legs and core) on Monday, Tuesday, Thursday and Friday. More volume for lifters ready to train more often.',
                'level' => 'Intermediate',
                'days_per_week' => 4,
            ],
            'rotations' => [
                [1, 'Heavy', 4, 6, 80],
                [2, 'Volume', 4, 10, 65],
                [3, 'Moderate', 3, 8, 72],
            ],
            'days' => ['Monday' => 'a', 'Tuesday' => 'b', 'Thursday' => 'c', 'Friday' => 'd'],
            'sessions' => [
                'a' => ['Push A', 'Pull A'],
                'b' => ['Legs A', 'Core A'],
                'c' => ['Push B', 'Pull B'],
                'd' => ['Legs B', 'Core B'],
            ],
            'groups' => [
                'Push A' => ['(Ben.) Bench press', '(Ben.) Overhead press', 'Tricep extensions'],
                'Pull A' => ['Seated row', 'Lat pull down', 'Bicep curls'],
                'Legs A' => ['(Ben.) Squat', 'Leg press', 'Leg extensions'],
                'Core A' => ['Weighted ab crunches', 'Plank'],
                'Push B' => ['(Ben.) Overhead press', 'Chest press', 'Pec fly', 'Assisted dips'],
                'Pull B' => ['Assisted pull ups', 'Reverse fly', 'Hammer curls'],
                'Legs B' => ['(Ben.) Deadlift', 'Walking lunges', 'Calve press'],
                'Core B' => ['Leg raises', 'Ab roller'],
            ],
        ],
    ];

    private const WEEKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $now = now();
        $library = DB::table('workouts')->orderBy('is_alternative')->orderBy('id')->get()->unique('equipment')->keyBy('equipment');

        foreach (self::PROGRAMMES as $definition) {
            if (DB::table('programmes')->where('slug', $definition['programme']['slug'])->exists()) {
                continue;
            }

            $programmeId = DB::table('programmes')->insertGetId([
                ...$definition['programme'],
                'is_default' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($definition['rotations'] as [$week, $name, $sets, $reps, $percent]) {
                DB::table('rotations')->insert([
                    'programme_id' => $programmeId, 'week' => $week, 'program' => $name, 'sets' => $sets,
                    'reps' => $reps, 'weight_percent' => $percent, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            foreach (self::WEEKDAYS as $weekday) {
                DB::table('days')->insert([
                    'programme_id' => $programmeId, 'day' => $weekday, 'session' => $definition['days'][$weekday] ?? null,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            foreach ($definition['sessions'] as $key => [$primary, $secondary]) {
                DB::table('workout_sessions')->insert([
                    'programme_id' => $programmeId, 'session' => $key, 'primary_muscle_group' => $primary,
                    'secondary_muscle_group' => $secondary, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            foreach ($definition['groups'] as $group => $equipmentList) {
                foreach ($equipmentList as $position => $equipment) {
                    $source = $library->get($equipment);

                    DB::table('workouts')->insert([
                        'programme_id' => $programmeId,
                        'session' => $group,
                        'exercise_no' => $position + 1,
                        'equipment' => $equipment,
                        'weight_1rm' => $source->weight_1rm ?? 0,
                        'display_name' => $source->display_name ?? null,
                        'is_benchmark' => $source->is_benchmark ?? str_starts_with($equipment, '(Ben.) '),
                        'description' => $source->description ?? null,
                        'video_url' => $source->video_url ?? null,
                        'is_alternative' => false,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    /**
     * Reverse the migrations. Their days, sessions, exercises and rotations go with them.
     */
    public function down(): void
    {
        DB::table('programmes')->whereIn('slug', array_map(fn (array $definition) => $definition['programme']['slug'], self::PROGRAMMES))->delete();
    }
};
