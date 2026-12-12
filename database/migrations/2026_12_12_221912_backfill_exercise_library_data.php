<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const BENCHMARK_PREFIX = '(Ben.) ';

    /**
     * Short, general how-to cues for the seeded exercises, keyed by equipment.
     *
     * @return array<string, string>
     */
    private function cues(): array
    {
        return [
            'Pec fly' => 'Sit tall with a slight bend in the elbows. Bring the handles together in front of your chest, squeeze, then open slowly.',
            'Chest press' => 'Handles level with mid-chest. Press forward without locking the elbows, then return under control.',
            'Close chest squeeze' => 'Press the dumbbells together over your chest with your hands close. Keep squeezing them together as you press up and lower.',
            '(Ben.) Bench press' => 'Feet flat, shoulder blades pulled back. Lower the bar to mid-chest, then press up and slightly back.',
            'Press ups' => 'Hands just wider than shoulders, body in a straight line. Lower your chest near the floor and push back up. Drop to your knees to make it easier.',
            'Shoulder raises' => 'Stand tall with a soft bend in the elbows. Raise the weights out to the side to shoulder height, then lower slowly.',
            '(Ben.) Overhead press' => 'Brace your core and squeeze your glutes. Press the bar straight up, moving your head back to let it pass, and finish with it over your mid-foot.',
            'Chicken flaps' => 'Hands at your shoulders, elbows out. Lift your elbows out and up to shoulder height, then lower with control.',
            'Reverse fly' => 'Hinge forward with a flat back. Raise the weights out to the sides by squeezing your shoulder blades, then lower slowly.',
            'Full arnold press' => 'Start with palms facing you at chin height. Rotate your palms forward as you press overhead, then reverse on the way down.',
            'Bicep curls' => 'Elbows pinned to your sides. Curl the weight up without swinging, then lower all the way.',
            'Tricep extensions' => 'Keep your upper arms still. Straighten your elbows fully, then bend them back under control.',
            'Black ball tricep exten.' => 'Hold the ball overhead with both hands. Lower it behind your head by bending your elbows, then straighten your arms.',
            'Assisted chin ups' => 'Palms facing you, hands shoulder-width apart. Pull your chest towards the bar, then lower until your arms are straight.',
            'Assisted dips' => 'Shoulders down and chest up. Lower until your upper arms are about level with the floor, then press back up.',
            'Seated row' => 'Sit tall. Pull the handle to your lower ribs by squeezing your shoulder blades, then let your arms straighten slowly.',
            'Lat pull down' => 'Lean back slightly. Pull the bar to your upper chest, leading with your elbows, then let it rise with control.',
            'Assisted pull ups' => 'Palms facing away, hands just wider than shoulders. Pull your chin over the bar, then lower fully.',
            'Seated push downs' => 'Keep your elbows by your sides and push the handle down until your arms are straight, then return slowly.',
            'Leg extensions' => 'Line your knees up with the pivot. Straighten your legs, pause, then lower slowly.',
            '(Ben.) Deadlift' => 'Bar over mid-foot, flat back, hips back. Push the floor away and stand tall, keeping the bar close. Lower the same way.',
            'Leg press' => 'Feet shoulder-width on the platform. Lower until your knees are about 90°, then push through your whole foot without locking your knees.',
            'Calve press' => 'Balls of your feet on the edge. Lower your heels for a stretch, then push up as high as you can.',
            '(Ben.) Squat' => 'Bar on your upper back, feet shoulder-width. Sit down between your hips until your thighs are about parallel, then stand up, knees tracking over toes.',
            'Weighted ab crunches' => 'Hold the weight at your chest. Curl your ribs towards your hips, pause, then lower slowly.',
            'Leg raises' => 'Lie flat with your lower back pressed down. Raise straight legs to vertical, then lower slowly without arching.',
            'Plank' => 'Forearms under shoulders, body in a straight line. Brace your stomach and glutes and hold.',
            'Sit ups' => 'Knees bent, feet flat. Sit up with control, then roll back down one vertebra at a time.',
            'Ab roller' => 'From your knees, roll forward as far as you can keep a flat back, then pull back using your stomach.',
        ];
    }

    /**
     * Home-friendly exercises offered as swaps when a user switches a programme exercise off.
     * They are not part of the programme itself.
     *
     * @return list<array{session: string, equipment: string, description: string}>
     */
    private function alternatives(): array
    {
        return [
            ['session' => 'Chest', 'equipment' => 'Dumbbell floor press', 'description' => 'Lie on the floor with knees bent. Press the dumbbells up over your chest, then lower until your upper arms touch the floor.'],
            ['session' => 'Chest', 'equipment' => 'Incline press ups', 'description' => 'Hands on a bench or step, body straight. Lower your chest to the edge and push back up. The higher the step, the easier it is.'],
            ['session' => 'Shoulders', 'equipment' => 'Pike press ups', 'description' => 'Hips high in an upside-down V. Bend your elbows to lower your head towards the floor, then push back up.'],
            ['session' => 'Shoulders', 'equipment' => 'Band pull aparts', 'description' => 'Hold a band at shoulder height with straight arms. Pull it apart by squeezing your shoulder blades, then return slowly.'],
            ['session' => 'Arms', 'equipment' => 'Hammer curls', 'description' => 'Palms facing each other and elbows at your sides. Curl up without swinging, then lower fully.'],
            ['session' => 'Arms', 'equipment' => 'Bench dips', 'description' => 'Hands on the edge of a bench behind you. Lower until your elbows are about 90°, then press back up. Bend your knees to make it easier.'],
            ['session' => 'Back', 'equipment' => 'Dumbbell row', 'description' => 'One hand and knee on a bench, flat back. Pull the dumbbell to your hip, then lower with control.'],
            ['session' => 'Back', 'equipment' => 'Superman hold', 'description' => 'Lie face down and lift your arms, chest and legs slightly off the floor. Hold, keeping your neck long.'],
            ['session' => 'Legs', 'equipment' => 'Goblet squat', 'description' => 'Hold a dumbbell at your chest. Squat down between your knees with your chest up, then stand.'],
            ['session' => 'Legs', 'equipment' => 'Walking lunges', 'description' => 'Step forward and lower until both knees are about 90°, then step through into the next lunge.'],
            ['session' => 'Abs', 'equipment' => 'Dead bug', 'description' => 'Lie on your back, arms up and knees over hips. Lower the opposite arm and leg while keeping your lower back down, then switch.'],
            ['session' => 'Abs', 'equipment' => 'Bicycle crunches', 'description' => 'Hands by your head. Bring each elbow towards the opposite knee as you straighten the other leg.'],
        ];
    }

    public function up(): void
    {
        foreach (DB::table('workouts')->get(['id', 'equipment']) as $workout) {
            $isBenchmark = str_starts_with($workout->equipment, self::BENCHMARK_PREFIX);

            DB::table('workouts')->where('id', $workout->id)->update([
                'display_name' => $isBenchmark ? substr($workout->equipment, strlen(self::BENCHMARK_PREFIX)) : $workout->equipment,
                'is_benchmark' => $isBenchmark,
                'description' => $this->cues()[$workout->equipment] ?? null,
            ]);
        }

        foreach ($this->alternatives() as $index => $alternative) {
            DB::table('workouts')->where('session', $alternative['session'])->where('equipment', $alternative['equipment'])->exists()
                || DB::table('workouts')->insert([
                    ...$alternative,
                    'exercise_no' => 90 + $index,
                    'display_name' => $alternative['equipment'],
                    'is_benchmark' => false,
                    'is_alternative' => true,
                    'weight_1rm' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        DB::table('workouts')->where('is_alternative', true)->whereIn('equipment', array_column($this->alternatives(), 'equipment'))->delete();
        DB::table('workouts')->update(['display_name' => null, 'is_benchmark' => false, 'description' => null]);
    }
};
