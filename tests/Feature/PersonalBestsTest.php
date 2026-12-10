<?php

use App\Models\CompletedWorkout;
use App\Models\User;
use App\Services\PersonalBests;
use Livewire\Livewire;

function logSet(User $user, string $equipment, float $weight, bool $isDeleted = false): void
{
    CompletedWorkout::create([
        'user_id' => $user->id,
        'equipment' => $equipment,
        'sets' => 5,
        'reps' => 5,
        'weight' => $weight,
        'is_deleted' => $isDeleted,
    ]);
}

test('personal bests are the heaviest weight per equipment and ignore deleted sets', function () {
    $user = User::factory()->create();
    logSet($user, '(Ben.) Squat', 185);
    logSet($user, '(Ben.) Squat', 225);
    logSet($user, '(Ben.) Squat', 315, isDeleted: true);
    logSet($user, '(Ben.) Deadlift', 275);
    logSet(User::factory()->create(), '(Ben.) Squat', 405);

    expect(app(PersonalBests::class)->maxWeights($user)->all())
        ->toEqual(['(Ben.) Squat' => 225.0, '(Ben.) Deadlift' => 275.0]);
});

test('benchmark bests list all four lifts with null for ones not logged', function () {
    $user = User::factory()->create();
    logSet($user, '(Ben.) Bench press', 205);

    expect(app(PersonalBests::class)->benchmarksFor($user))->toEqual([
        ['name' => 'Overhead press', 'lbs' => null],
        ['name' => 'Bench press', 'lbs' => 205.0],
        ['name' => 'Squat', 'lbs' => null],
        ['name' => 'Deadlift', 'lbs' => null],
    ]);
});

test('an achievement unlocks at exactly its threshold', function (float $weight, bool $unlocked) {
    $user = User::factory()->create();
    logSet($user, '(Ben.) Bench press', $weight);
    $this->actingAs($user);

    $achievement = Livewire::test('pages.dashboard')
        ->get('achievements')
        ->firstWhere('name', 'Bench press 225lb (2 plates)');

    expect($achievement->unlocked)->toBe($unlocked);
})->with([
    'just under' => [222.5, false],
    'exactly' => [225, true],
]);

test('a deleted set does not unlock an achievement', function () {
    $user = User::factory()->create();
    logSet($user, '(Ben.) Bench press', 225, isDeleted: true);
    $this->actingAs($user);

    $achievement = Livewire::test('pages.dashboard')
        ->get('achievements')
        ->firstWhere('name', 'Bench press 225lb (2 plates)');

    expect($achievement->unlocked)->toBeFalse()
        ->and($achievement->not_started)->toBeTrue();
});
