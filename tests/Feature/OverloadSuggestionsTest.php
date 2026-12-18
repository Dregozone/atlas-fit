<?php

use App\Models\CompletedWorkout;
use App\Models\Rotation;
use App\Models\TrainingMax;
use App\Models\User;
use App\Models\Workout;
use App\Services\OverloadSuggestions;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/**
 * Week 1 of the rotation (5 sets × 5 reps at 80%) runs from Monday 6 July 2026 for these users.
 */
function overloadUser(array $attributes = []): User
{
    return User::factory()->create(['programme_started_on' => '2026-07-06', 'timezone' => 'UTC', 'onboarded_at' => now(), ...$attributes]);
}

function logSession(User $user, string $moment, string $equipment, array $reps, float $weight, ?int $rpe = null): void
{
    test()->travelTo(Carbon::parse($moment));

    $workout = CompletedWorkout::factory()->for($user)->create([
        'equipment' => $equipment,
        'sets' => count($reps),
        'reps' => min($reps),
        'weight' => $weight,
        'rpe' => $rpe,
    ]);

    if (count(array_unique($reps)) > 1) {
        foreach ($reps as $index => $setReps) {
            $workout->completedSets()->create(['set_no' => $index + 1, 'reps' => $setReps, 'weight' => $weight]);
        }
    }

    test()->travelBack();
}

function exercise(string $equipment): Workout
{
    return Workout::where('equipment', $equipment)->firstOrFail();
}

test('there is no suggestion without history', function () {
    expect((new OverloadSuggestions(overloadUser()))->for(exercise('(Ben.) Squat')))->toBeNull();
});

test('hitting every planned rep suggests the next increment', function (string $equipment, float $suggested, string $message) {
    $user = overloadUser();
    logSession($user, '2026-07-06 09:00', $equipment, [5, 5, 5, 5, 5], 185);

    $suggestion = (new OverloadSuggestions($user))->for(exercise($equipment));

    expect($suggestion)
        ->type->toBe(OverloadSuggestions::TYPE_INCREASE)
        ->suggested_weight->toEqual($suggested)
        ->message->toBe($message);
})->with([
    'lower body adds 5 lbs' => ['(Ben.) Squat', 190, 'Last time you hit 5×5 at 185 lbs — try 190 lbs.'],
    'upper body adds 2.5 lbs' => ['(Ben.) Bench press', 187.5, 'Last time you hit 5×5 at 185 lbs — try 187.5 lbs.'],
]);

test('a hard session (RPE above 8) does not suggest adding weight', function () {
    $user = overloadUser();
    logSession($user, '2026-07-06 09:00', '(Ben.) Squat', [5, 5, 5, 5, 5], 185, rpe: 9);

    expect((new OverloadSuggestions($user))->for(exercise('(Ben.) Squat')))->toBeNull();
});

test('missing reps once gives no suggestion', function () {
    $user = overloadUser();
    logSession($user, '2026-07-06 09:00', '(Ben.) Squat', [5, 5, 5, 5, 5], 185);
    logSession($user, '2026-07-08 09:00', '(Ben.) Squat', [5, 5, 4, 4, 3], 190);

    expect((new OverloadSuggestions($user))->for(exercise('(Ben.) Squat')))->toBeNull();
});

test('missing reps in two sessions in a row suggests a deload to 90%', function () {
    $user = overloadUser();
    logSession($user, '2026-07-06 09:00', '(Ben.) Squat', [5, 5, 4, 4, 3], 200);
    logSession($user, '2026-07-08 09:00', '(Ben.) Squat', [5, 4, 4, 3, 3], 200);

    expect((new OverloadSuggestions($user))->for(exercise('(Ben.) Squat')))
        ->type->toBe(OverloadSuggestions::TYPE_DELOAD)
        ->suggested_weight->toEqual(180)
        ->message->toBe('Missed reps two sessions running — deload to 180 lbs and build back up.');
});

test('deleted and other users\' sessions are ignored', function () {
    $user = overloadUser();
    logSession($user, '2026-07-06 09:00', '(Ben.) Squat', [5, 5, 5, 5, 5], 185);
    CompletedWorkout::query()->update(['is_deleted' => true]);
    logSession(overloadUser(), '2026-07-06 09:00', '(Ben.) Squat', [5, 5, 5, 5, 5], 185);

    expect((new OverloadSuggestions($user))->for(exercise('(Ben.) Squat')))->toBeNull();
});

test('the suggestion respects the kg unit', function (string $equipment, string $message) {
    $user = overloadUser(['weight_unit' => 'kg']);
    logSession($user, '2026-07-06 09:00', $equipment, [5, 5, 5, 5, 5], 100 * 2.20462);

    expect((new OverloadSuggestions($user))->for(exercise($equipment))['message'])->toBe($message);
})->with([
    'lower body adds 2.5 kg' => ['(Ben.) Deadlift', 'Last time you hit 5×5 at 100 kg — try 102.5 kg.'],
    'upper body adds 1.25 kg' => ['(Ben.) Overhead press', 'Last time you hit 5×5 at 100 kg — try 101.3 kg.'],
]);

test('accepting an increase raises the training max by the increment at this week\'s percentage', function () {
    $user = overloadUser();
    TrainingMax::factory()->for($user)->create(['equipment' => '(Ben.) Squat', 'one_rep_max_lbs' => 231]);
    logSession($user, '2026-07-06 09:00', '(Ben.) Squat', [5, 5, 5, 5, 5], 185);
    $rotation = Rotation::where('week', 1)->firstOrFail();
    $suggestions = new OverloadSuggestions($user);

    $max = $suggestions->accept(exercise('(Ben.) Squat'), $rotation);

    expect($max->one_rep_max_lbs)->toEqual(237.25)
        ->and($suggestions->for(exercise('(Ben.) Squat')))->toBeNull();
});

test('accepting a deload lowers the training max to 90%', function () {
    $user = overloadUser();
    TrainingMax::factory()->for($user)->create(['equipment' => '(Ben.) Squat', 'one_rep_max_lbs' => 250]);
    logSession($user, '2026-07-06 09:00', '(Ben.) Squat', [5, 4, 4, 3, 3], 200);
    logSession($user, '2026-07-08 09:00', '(Ben.) Squat', [5, 4, 4, 3, 3], 200);

    $max = (new OverloadSuggestions($user))->accept(exercise('(Ben.) Squat'), Rotation::where('week', 1)->firstOrFail());

    expect($max->one_rep_max_lbs)->toEqual(225.0);
});

test('the dashboard shows the suggestion next to the exercise and accepting it raises the max', function () {
    // Monday 13 July 2026 is a session "a" day (Chest + Shoulders) in week 2 (3 × 12 at 50%).
    $user = overloadUser();
    logSession($user, '2026-07-06 09:00', '(Ben.) Bench press', [5, 5, 5, 5, 5], 185);
    $this->travelTo(Carbon::parse('2026-07-13 09:00'));
    $this->actingAs($user);

    Livewire::test('pages.dashboard')
        ->assertSee('Last time you hit 5×5 at 185 lbs — try 187.5 lbs.')
        ->call('acceptSuggestion', exercise('(Ben.) Bench press')->id)
        ->assertDispatched('celebrate', message: 'Training max raised — go get it!')
        ->assertDontSee('Last time you hit 5×5 at 185 lbs');

    expect($user->trainingMaxes()->where('equipment', '(Ben.) Bench press')->value('one_rep_max_lbs'))->toEqual(375.0);
});
