<?php

use App\Models\CompletedWorkout;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function logOn(User $user, string $moment, array $attributes = []): CompletedWorkout
{
    return CompletedWorkout::factory()->for($user)->create($attributes + ['created_at' => Carbon::parse($moment)]);
}

test('guests cannot see workout history', function () {
    $this->get(route('workouts.history'))->assertRedirect(route('login'));
});

test('the workouts page links to the full history', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('workouts'))->assertOk()->assertSee(route('workouts.history'));
});

test('history lists the user\'s own non-deleted workouts newest first, 25 to a page', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);
    foreach (range(1, 26) as $day) {
        logOn($user, sprintf('2026-06-%02d 09:00', $day), ['equipment' => "Exercise {$day}"]);
    }
    logOn($user, '2026-06-27 09:00', ['equipment' => 'Deleted lift', 'is_deleted' => true]);
    logOn(User::factory()->create(), '2026-06-27 09:00', ['equipment' => 'Someone else\'s lift']);
    $this->actingAs($user);

    $firstPage = Livewire::test('pages.workout-history')->get('workouts');
    $secondPage = Livewire::test('pages.workout-history')->call('gotoPage', 2)->get('workouts');

    expect($firstPage->total())->toBe(26)
        ->and($firstPage->getCollection()->pluck('equipment')->first())->toBe('Exercise 26')
        ->and($firstPage->getCollection())->toHaveCount(25)
        ->and($secondPage->getCollection()->pluck('equipment')->all())->toBe(['Exercise 1']);
});

test('history can be filtered by exercise and by date range in the user\'s timezone', function () {
    $user = User::factory()->create(['timezone' => 'America/New_York']);
    logOn($user, '2026-06-01 15:00', ['equipment' => '(Ben.) Squat']);
    logOn($user, '2026-06-10 15:00', ['equipment' => '(Ben.) Squat']);
    logOn($user, '2026-06-10 15:00', ['equipment' => '(Ben.) Deadlift']);
    // 02:00 UTC on 21 June is still 20 June in New York.
    logOn($user, '2026-06-21 02:00', ['equipment' => '(Ben.) Squat']);
    $this->actingAs($user);

    $byExercise = Livewire::test('pages.workout-history')->set('exercise', '(Ben.) Squat')->get('workouts');
    $byDates = Livewire::test('pages.workout-history')->set('from', '2026-06-05')->set('to', '2026-06-20')->get('workouts');

    expect($byExercise->total())->toBe(3)
        ->and($byDates->total())->toBe(3)
        ->and($byDates->getCollection()->pluck('equipment')->all())->toBe(['(Ben.) Squat', '(Ben.) Deadlift', '(Ben.) Squat']);
});

test('users can edit their own entries', function () {
    $user = User::factory()->create();
    $workout = CompletedWorkout::factory()->for($user)->create(['equipment' => '(Ben.) Squat', 'sets' => 3, 'reps' => 5, 'weight' => 815]);
    $this->actingAs($user);

    Livewire::test('pages.workout-history')
        ->call('editWorkout', $workout->id)
        ->assertSet('weight', 815.0)
        ->set('equipment', '(Ben.) Deadlift')
        ->set('sets', 5)
        ->set('weight', 185)
        ->set('notes', 'Typo fixed')
        ->call('updateWorkout')
        ->assertHasNoErrors()
        ->assertDispatched('celebrate', message: 'Workout updated.');

    expect($workout->fresh())
        ->equipment->toBe('(Ben.) Deadlift')
        ->sets->toBe(5)
        ->reps->toBe(5)
        ->weight->toEqual(185)
        ->notes->toBe('Typo fixed');
});

test('editing an entry can switch it to individual sets', function () {
    $user = User::factory()->create();
    $workout = CompletedWorkout::factory()->for($user)->create(['equipment' => '(Ben.) Squat', 'sets' => 2, 'reps' => 5, 'weight' => 185]);
    $this->actingAs($user);

    Livewire::test('pages.workout-history')
        ->call('editWorkout', $workout->id)
        ->set('logIndividually', true)
        ->assertSet('setRows', [['reps' => 5, 'weight' => 185.0], ['reps' => 5, 'weight' => 185.0]])
        ->set('setRows.1.reps', 3)
        ->call('updateWorkout')
        ->assertHasNoErrors();

    expect($workout->fresh()->completedSets->pluck('reps')->all())->toBe([5, 3]);
});

test('edits use the same validation as logging', function () {
    $user = User::factory()->create();
    $workout = CompletedWorkout::factory()->for($user)->create(['sets' => 3, 'reps' => 5, 'weight' => 185]);
    $this->actingAs($user);

    Livewire::test('pages.workout-history')
        ->call('editWorkout', $workout->id)
        ->set('sets', 0)
        ->set('reps', 101)
        ->set('weight', 5000)
        ->call('updateWorkout')
        ->assertHasErrors(['sets', 'reps', 'weight']);

    expect($workout->fresh())->sets->toBe(3)->weight->toEqual(185);
});

test('editing another user\'s entry returns 404', function (string $method, bool $takesId) {
    $otherWorkout = CompletedWorkout::factory()->create(['weight' => 185]);
    $this->actingAs(User::factory()->create());

    Livewire::test('pages.workout-history')
        ->set('editingId', $otherWorkout->id)
        ->call($method, ...($takesId ? [$otherWorkout->id] : []))
        ->assertNotFound();

    expect($otherWorkout->fresh())->weight->toEqual(185)->is_deleted->toBeFalse();
})->with([
    'open for editing' => ['editWorkout', true],
    'save' => ['updateWorkout', false],
    'delete' => ['deleteWorkout', true],
]);

test('deleting from history soft deletes the entry', function () {
    $user = User::factory()->create();
    $workout = CompletedWorkout::factory()->for($user)->create();
    $this->actingAs($user);

    Livewire::test('pages.workout-history')->call('deleteWorkout', $workout->id);

    expect($workout->fresh()->is_deleted)->toBeTrue();
});
