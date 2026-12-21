<?php

use App\Models\CompletedWorkout;
use App\Models\TrainingMax;
use App\Models\User;
use App\Models\Workout;
use Livewire\Livewire;

/** Mondays are seeded with session "a": Chest (primary) then Shoulders (secondary). */
const SESSION_MONDAY = '2026-12-14 09:00:00';

const SESSION_TUESDAY_REST = '2026-12-15 09:00:00';

/**
 * A user in week 1 of the rotation (Heavy: 5 sets × 5 reps at 80% of 1RM).
 */
function sessionUser(): User
{
    return User::factory()->create(['programme_started_on' => '2026-12-14']);
}

test('guests are redirected to the login page', function () {
    $this->get(route('session'))->assertRedirect(route('login'));
});

test('the checklist lists today\'s included exercises, primary first, on a training day', function () {
    $this->travelTo(SESSION_MONDAY);
    $user = sessionUser();
    $user->excludedWorkouts()->attach(Workout::where('equipment', 'Pec fly')->value('id'));
    $this->actingAs($user);

    $component = Livewire::test('pages.session');
    $equipment = $component->get('plan')->pluck('equipment');

    expect($equipment)->not->toContain('Pec fly')
        ->and($equipment->first())->toBe('Chest press')
        ->and($equipment->search('(Ben.) Bench press'))->toBeLessThan($equipment->search('Shoulder raises'))
        ->and($equipment)->toHaveCount(9);

    $component->assertSee('Chest press')->assertSee('0 of 9 done');
});

test('the checklist is empty on a rest day', function () {
    $this->travelTo(SESSION_TUESDAY_REST);
    $this->actingAs(sessionUser());

    Livewire::test('pages.session')
        ->assertSet('entries', [])
        ->assertSee('Rest day — nothing on the plan today.');
});

test('done logs the exercise with its target weight and the rotation\'s sets and reps', function () {
    $this->travelTo(SESSION_MONDAY);
    $user = sessionUser();
    TrainingMax::factory()->for($user)->create(['equipment' => '(Ben.) Bench press', 'one_rep_max_lbs' => 200]);
    $this->actingAs($user);

    $component = Livewire::test('pages.session');
    $benchIndex = $component->get('plan')->search(fn (Workout $workout) => $workout->equipment === '(Ben.) Bench press');

    $component->call('done', $benchIndex)
        ->assertHasNoErrors()
        ->assertDispatched('set-done')
        ->assertSee('1 of 10 done');

    $logged = CompletedWorkout::where('user_id', $user->id)->sole();

    expect($logged->equipment)->toBe('(Ben.) Bench press')
        ->and($logged->sets)->toBe(5)
        ->and($logged->reps)->toBe(5)
        ->and((float) $logged->weight)->toBe(160.0);
});

test('without a target weight the user\'s own last weight is pre-filled', function () {
    $this->travelTo(SESSION_MONDAY);
    $user = sessionUser();
    CompletedWorkout::factory()->for($user)->create(['equipment' => 'Chest press', 'weight' => 70, 'created_at' => now()->subWeek()]);
    CompletedWorkout::factory()->for(User::factory())->create(['equipment' => 'Shoulder raises', 'weight' => 40, 'created_at' => now()->subDay()]);
    $this->actingAs($user);

    $component = Livewire::test('pages.session');
    $plan = $component->get('plan')->pluck('equipment');

    expect($component->get('entries')[$plan->search('Chest press')]['weight'])->toEqual(70)
        ->and($component->get('entries')[$plan->search('Shoulder raises')]['weight'])->toBeNull();
});

test('adjusted values are logged instead of the pre-filled ones', function () {
    $this->travelTo(SESSION_MONDAY);
    $user = sessionUser();
    $this->actingAs($user);

    Livewire::test('pages.session')
        ->set('entries.0.sets', 3)
        ->set('entries.0.reps', 10)
        ->set('entries.0.weight', 42.5)
        ->call('done', 0)
        ->assertHasNoErrors();

    $logged = CompletedWorkout::where('user_id', $user->id)->sole();

    expect([$logged->equipment, $logged->sets, $logged->reps, (float) $logged->weight])->toBe(['Pec fly', 3, 10, 42.5]);
});

test('invalid adjusted values are not logged', function () {
    $this->travelTo(SESSION_MONDAY);
    $user = sessionUser();
    $this->actingAs($user);

    Livewire::test('pages.session')
        ->set('entries.0.reps', 0)
        ->call('done', 0)
        ->assertHasErrors(['entries.0.reps']);

    expect(CompletedWorkout::where('user_id', $user->id)->exists())->toBeFalse();
});

test('exercises already logged today show as done', function () {
    $this->travelTo(SESSION_MONDAY);
    $user = sessionUser();
    CompletedWorkout::factory()->for($user)->create(['equipment' => 'Chest press', 'created_at' => now()->subHour()]);
    CompletedWorkout::factory()->for($user)->create(['equipment' => 'Pec fly', 'created_at' => now()->subDay()]);
    CompletedWorkout::factory()->for(User::factory())->create(['equipment' => 'Close chest squeeze', 'created_at' => now()->subHour()]);
    $this->actingAs($user);

    $component = Livewire::test('pages.session')->assertSee('1 of 10 done');

    expect($component->get('progress')['done'])->toBe(1)
        ->and($component->get('progress')['next'])->toBe(0);
});

test('finishing every exercise, done or skipped, shows the summary and celebrates', function () {
    $this->travelTo(SESSION_MONDAY);
    $this->actingAs(sessionUser());

    $component = Livewire::test('pages.session');

    foreach (range(1, 9) as $index) {
        $component->call('skip', $index);
    }

    $component->assertDontSee('Session complete!')
        ->call('done', 0)
        ->assertSee('Session complete!')
        ->assertSee('1 exercise done, 9 skipped')
        ->assertDispatched('celebrate', message: 'Session complete — outstanding work!', big: true);
});

test('an exercise that is not on today\'s plan cannot be logged', function () {
    $this->travelTo(SESSION_MONDAY);
    $this->actingAs(sessionUser());

    Livewire::test('pages.session')->call('done', 99)->assertNotFound();
});

test('the dashboard offers today\'s session on training days only', function () {
    $this->actingAs(sessionUser());

    $this->travelTo(SESSION_MONDAY);
    $this->get(route('dashboard'))->assertOk()->assertSee("Start today's session", false);

    $this->travelTo(SESSION_TUESDAY_REST);
    $this->get(route('dashboard'))->assertOk()->assertDontSee("Start today's session", false);
});

test('picking an exercise on the workouts form repeats the user\'s own last set', function () {
    $user = User::factory()->create();
    CompletedWorkout::factory()->for($user)->create(['equipment' => 'Leg press', 'sets' => 4, 'reps' => 10, 'weight' => 200, 'created_at' => now()->subDays(3)]);
    CompletedWorkout::factory()->for(User::factory())->create(['equipment' => 'Leg press', 'sets' => 5, 'reps' => 5, 'weight' => 300, 'created_at' => now()->subDay()]);
    $this->actingAs($user);

    Livewire::test('pages.workouts')
        ->set('equipment', 'Leg press')
        ->assertSet('sets', 4)
        ->assertSet('reps', 10)
        ->assertSet('weight', 200.0)
        ->assertSee('Repeating last time');
});

test('picking an exercise the user has never logged keeps the defaults, whatever others logged', function () {
    CompletedWorkout::factory()->for(User::factory())->create(['equipment' => 'Leg press', 'sets' => 5, 'reps' => 5, 'weight' => 300]);
    $this->actingAs(User::factory()->create());

    Livewire::test('pages.workouts')
        ->set('equipment', 'Leg press')
        ->assertSet('sets', 3)
        ->assertSet('reps', 5)
        ->assertSet('weight', 0.0)
        ->assertDontSee('Repeating last time');
});
