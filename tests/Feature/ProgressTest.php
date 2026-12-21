<?php

use App\Models\CompletedWorkout;
use App\Models\User;
use App\Services\StrengthProgress;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function logLift(User $user, string $moment, string $equipment, float $weight, int $reps = 5, int $sets = 3, bool $isDeleted = false): void
{
    CompletedWorkout::factory()->for($user)->create(compact('equipment', 'weight', 'reps', 'sets') + [
        'is_deleted' => $isDeleted,
        'created_at' => Carbon::parse($moment),
    ]);
}

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-07-15 12:00'));
});

test('guests cannot see the progress page', function () {
    $this->get(route('progress'))->assertRedirect(route('login'));
});

test('the progress page loads without data and shows an empty state per lift', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('progress'))
        ->assertOk()
        ->assertSee('No squat logged in this period.')
        ->assertSee('No deadlift logged in this period.')
        ->assertSee('No workouts in this period.');
});

test('the progress page loads with data and draws the charts', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);
    logLift($user, '2026-07-01 09:00', '(Ben.) Squat', 185);
    logLift($user, '2026-07-08 09:00', '(Ben.) Squat', 195);
    $this->actingAs($user);

    $this->get(route('progress'))
        ->assertOk()
        ->assertSee('data-test="lift-chart"', false)
        ->assertSee('data-test="weekly-volume-chart"', false)
        ->assertSee('No bench press logged in this period.');
});

test('the progress page is linked in the navigation', function () {
    $this->actingAs(User::factory()->create(['onboarded_at' => now()]));

    $this->get(route('workouts'))->assertSee(route('progress'));
});

test('lift charts plot the best e1RM per day from the user\'s own non-deleted workouts', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);
    logLift($user, '2026-07-01 09:00', '(Ben.) Squat', 185, reps: 5);
    logLift($user, '2026-07-01 18:00', '(Ben.) Squat', 200, reps: 1);
    logLift($user, '2026-07-08 09:00', '(Ben.) Squat', 300, reps: 5, isDeleted: true);
    logLift($user, '2026-07-08 09:00', '(Ben.) Squat', 195, reps: 3);
    logLift(User::factory()->create(['timezone' => 'UTC']), '2026-07-08 09:00', '(Ben.) Squat', 405);

    $points = (new StrengthProgress($user))->liftPoints('(Ben.) Squat', '1m');

    expect($points)->toBe([
        ['date' => '2026-07-01', 'label' => 'Wed 1 Jul 2026', 'e1rm' => 215.8],
        ['date' => '2026-07-08', 'label' => 'Wed 8 Jul 2026', 'e1rm' => 214.5],
    ]);
});

test('ranges longer than 3 months plot the best e1RM per week', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);
    logLift($user, '2026-03-02 09:00', '(Ben.) Deadlift', 225, reps: 1);
    logLift($user, '2026-03-05 09:00', '(Ben.) Deadlift', 245, reps: 1);
    logLift($user, '2026-03-10 09:00', '(Ben.) Deadlift', 235, reps: 1);
    $progress = new StrengthProgress($user);

    expect($progress->isWeekly('6m'))->toBeTrue()
        ->and($progress->isWeekly('3m'))->toBeFalse()
        ->and($progress->liftPoints('(Ben.) Deadlift', '6m'))->toBe([
            ['date' => '2026-03-02', 'label' => 'Week of 2 Mar 2026', 'e1rm' => 245.0],
            ['date' => '2026-03-09', 'label' => 'Week of 9 Mar 2026', 'e1rm' => 235.0],
        ]);
});

test('weekly totals sum volume and count training days, including empty weeks', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);
    logLift($user, '2026-07-06 09:00', '(Ben.) Squat', 100, reps: 5, sets: 3);
    logLift($user, '2026-07-06 10:00', '(Ben.) Bench press', 50, reps: 10, sets: 2);
    logLift($user, '2026-07-08 09:00', '(Ben.) Squat', 100, reps: 5, sets: 1);
    logLift($user, '2026-07-09 09:00', '(Ben.) Squat', 999, isDeleted: true);

    $weeks = collect((new StrengthProgress($user))->weeklyPoints('1m'))->keyBy('date');

    expect($weeks['2026-07-06'])->toMatchArray(['volume' => 3000.0, 'sessions' => 2])
        ->and($weeks['2026-06-29'])->toMatchArray(['volume' => 0.0, 'sessions' => 0])
        ->and($weeks->keys()->last())->toBe('2026-07-13');
});

test('changing the range updates the charts', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);
    logLift($user, '2026-02-02 09:00', '(Ben.) Squat', 185);
    $this->actingAs($user);

    Livewire::test('pages.progress')
        ->assertSee('No squat logged in this period.')
        ->call('setRange', '6m')
        ->assertSet('range', '6m')
        ->assertDontSee('No squat logged in this period.')
        ->call('setRange', 'forever')
        ->assertSet('range', '3m');
});
