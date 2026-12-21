<?php

use App\Models\CompletedWorkout;
use App\Models\User;
use App\Services\TrainingMaxes;
use Livewire\Livewire;

test('logging sets individually creates one row per set and a heaviest-set summary', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages.workouts')
        ->set('equipment', '(Ben.) Squat')
        ->set('logIndividually', true)
        ->set('setRows', [
            ['reps' => 5, 'weight' => 185],
            ['reps' => 5, 'weight' => 185],
            ['reps' => 4, 'weight' => 195],
        ])
        ->set('notes', 'Last set was a grind')
        ->set('rpe', 9)
        ->call('logWorkout')
        ->assertHasNoErrors();

    $workout = CompletedWorkout::where('user_id', $user->id)->sole();
    expect($workout)
        ->sets->toBe(3)
        ->reps->toBe(4)
        ->weight->toEqual(195)
        ->notes->toBe('Last set was a grind')
        ->rpe->toBe(9)
        ->and($workout->completedSets->map->only('set_no', 'reps', 'weight')->all())->toEqual([
            ['set_no' => 1, 'reps' => 5, 'weight' => 185.0],
            ['set_no' => 2, 'reps' => 5, 'weight' => 185.0],
            ['set_no' => 3, 'reps' => 4, 'weight' => 195.0],
        ]);
});

test('turning on individual sets pre-fills one row per set from the quick entry', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages.workouts')
        ->set('sets', 2)
        ->set('reps', 8)
        ->set('weight', 100)
        ->set('logIndividually', true)
        ->assertSet('setRows', [['reps' => 8, 'weight' => 100.0], ['reps' => 8, 'weight' => 100.0]]);
});

test('each individual set is validated', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages.workouts')
        ->set('equipment', '(Ben.) Squat')
        ->set('logIndividually', true)
        ->set('setRows', [['reps' => 0, 'weight' => 100], ['reps' => 5, 'weight' => -5]])
        ->set('rpe', 11)
        ->call('logWorkout')
        ->assertHasErrors(['setRows.0.reps', 'setRows.1.weight', 'rpe']);

    expect(CompletedWorkout::count())->toBe(0);
});

test('a workout without individual sets is that many identical sets', function () {
    $workout = CompletedWorkout::factory()->create(['sets' => 3, 'reps' => 5, 'weight' => 185]);

    expect($workout->setsBreakdown()->all())->toBe([
        ['set_no' => 1, 'reps' => 5, 'weight' => 185.0],
        ['set_no' => 2, 'reps' => 5, 'weight' => 185.0],
        ['set_no' => 3, 'reps' => 5, 'weight' => 185.0],
    ])->and($workout->volume())->toEqual(2775.0);
});

test('old single-line workouts display exactly as before', function () {
    $user = User::factory()->create();
    CompletedWorkout::factory()->for($user)->create(['equipment' => '(Ben.) Squat', 'sets' => 3, 'reps' => 5, 'weight' => 185]);
    $this->actingAs($user);

    $this->get(route('workouts'))->assertOk()->assertSeeText('3 sets × 5 reps · 185 lbs');
});

test('individual sets are listed with their reps and weights', function () {
    $user = User::factory()->create();
    $workout = CompletedWorkout::factory()->for($user)->create(['equipment' => '(Ben.) Squat', 'sets' => 2, 'reps' => 3, 'weight' => 205, 'rpe' => 8]);
    $workout->completedSets()->createMany([
        ['set_no' => 1, 'reps' => 5, 'weight' => 185],
        ['set_no' => 2, 'reps' => 3, 'weight' => 205],
    ]);
    $this->actingAs($user);

    $this->get(route('workouts'))->assertOk()->assertSeeText('5 × 185, 3 × 205 lbs')->assertSeeText('RPE 8');
});

test('the estimated 1RM uses the best individual set', function () {
    $user = User::factory()->create();
    $workout = CompletedWorkout::factory()->for($user)->create(['equipment' => '(Ben.) Squat', 'sets' => 2, 'reps' => 1, 'weight' => 225]);
    $workout->completedSets()->createMany([
        ['set_no' => 1, 'reps' => 10, 'weight' => 200],
        ['set_no' => 2, 'reps' => 1, 'weight' => 225],
    ]);

    expect((new TrainingMaxes($user))->bestEstimateFor('(Ben.) Squat'))
        ->toBe(['e1rm' => 266.67, 'weight' => 200.0, 'reps' => 10]);
});

test('logging individual sets raises the training max from the best set', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages.workouts')
        ->set('equipment', '(Ben.) Squat')
        ->set('logIndividually', true)
        ->set('setRows', [['reps' => 10, 'weight' => 150], ['reps' => 1, 'weight' => 170]])
        ->call('logWorkout')
        ->assertDispatched('celebrate', message: 'New PB: squat e1RM 200 lbs!', big: true);

    expect($user->trainingMaxes()->where('equipment', '(Ben.) Squat')->value('one_rep_max_lbs'))->toEqual(200.0);
});
