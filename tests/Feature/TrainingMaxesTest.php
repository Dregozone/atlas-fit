<?php

use App\Models\CompletedWorkout;
use App\Models\Rotation;
use App\Models\TrainingMax;
use App\Models\User;
use App\Services\OneRepMax;
use Carbon\Carbon;
use Livewire\Livewire;

/**
 * Monday 6 July 2026 is session "a" (Chest + Shoulders), which includes the bench press. A user
 * created that day starts their programme that week, so they are in rotation week 1.
 */
function travelToBenchDay(): Rotation
{
    test()->travelTo(Carbon::parse('2026-07-06 09:00'));

    return Rotation::where('week', 1)->firstOrFail();
}

function logWorkout(User $user, string $equipment, float $weight, int $reps)
{
    test()->actingAs($user);

    return Livewire::test('pages.workouts')
        ->set('equipment', $equipment)
        ->set('sets', 3)
        ->set('reps', $reps)
        ->set('weight', $weight)
        ->call('logWorkout');
}

test('the dashboard shows the target weight when the user has a max', function () {
    $rotation = travelToBenchDay();
    $user = User::factory()->create();
    TrainingMax::factory()->for($user)->create(['equipment' => '(Ben.) Bench press', 'one_rep_max_lbs' => 231]);
    $this->actingAs($user);

    $expected = OneRepMax::formatLbs(OneRepMax::targetWeight(231, (float) $rotation->weight_percent));

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee($expected.' lbs')
        ->assertSee('data-test="target-weight"', false);
});

test('the dashboard shows the percentage and a set your max link without a max', function () {
    $rotation = travelToBenchDay();
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee($rotation->weight_percent.'% 1RM')
        ->assertSee('Set your max')
        ->assertSee(route('settings.training-maxes'))
        ->assertDontSee('data-test="target-weight"', false);
});

test('the schedule page shows this week\'s target weight', function () {
    $rotation = travelToBenchDay();
    $user = User::factory()->create();
    TrainingMax::factory()->for($user)->create(['equipment' => '(Ben.) Squat', 'one_rep_max_lbs' => 300]);
    $this->actingAs($user);

    $this->get(route('schedule'))
        ->assertOk()
        ->assertSee(OneRepMax::formatLbs(OneRepMax::targetWeight(300, (float) $rotation->weight_percent)).' lbs');
});

test('logging a set estimates a max when there is none', function () {
    $user = User::factory()->create();

    logWorkout($user, '(Ben.) Squat', 205, 5);

    $max = $user->trainingMaxes()->where('equipment', '(Ben.) Squat')->sole();
    expect($max->one_rep_max_lbs)->toBe(239.17)
        ->and($max->source)->toBe(TrainingMax::SOURCE_ESTIMATED);
});

test('logging a heavier set raises the max, a lighter one never lowers it', function () {
    $user = User::factory()->create();
    TrainingMax::factory()->for($user)->create(['equipment' => '(Ben.) Squat', 'one_rep_max_lbs' => 250]);

    logWorkout($user, '(Ben.) Squat', 185, 5);
    expect($user->trainingMaxes()->sole()->only('one_rep_max_lbs', 'source'))
        ->toBe(['one_rep_max_lbs' => 250.0, 'source' => TrainingMax::SOURCE_MANUAL]);

    logWorkout($user, '(Ben.) Squat', 245, 5);
    expect($user->trainingMaxes()->sole()->only('one_rep_max_lbs', 'source'))
        ->toBe(['one_rep_max_lbs' => 285.83, 'source' => TrainingMax::SOURCE_ESTIMATED]);
});

test('a set only changes the max of the user who logged it', function () {
    $user = User::factory()->create();
    $other = TrainingMax::factory()->create(['equipment' => '(Ben.) Squat', 'one_rep_max_lbs' => 100]);

    logWorkout($user, '(Ben.) Squat', 300, 1);

    expect($other->fresh()->one_rep_max_lbs)->toBe(100.0);
});

test('a new best estimated 1RM on a benchmark lift is celebrated as a PB', function () {
    $user = User::factory()->create();
    CompletedWorkout::create(['user_id' => $user->id, 'equipment' => '(Ben.) Squat', 'sets' => 3, 'reps' => 5, 'weight' => 185, 'is_deleted' => false]);

    logWorkout($user, '(Ben.) Squat', 198, 5)
        ->assertDispatched('celebrate', message: 'New PB: squat e1RM 231 lbs!', big: true);
});

test('a set below the best estimated 1RM is not a PB', function () {
    $user = User::factory()->create();
    CompletedWorkout::create(['user_id' => $user->id, 'equipment' => '(Ben.) Squat', 'sets' => 1, 'reps' => 1, 'weight' => 300, 'is_deleted' => false]);

    logWorkout($user, '(Ben.) Squat', 205, 5)
        ->assertDispatched('celebrate', message: 'Workout logged — great work!');
});

test('personal bests show the best estimated 1RM and the set it came from', function () {
    $user = User::factory()->create();
    foreach ([[225, 1], [205, 5], [300, 1, true]] as $set) {
        CompletedWorkout::create(['user_id' => $user->id, 'equipment' => '(Ben.) Bench press', 'sets' => 1, 'reps' => $set[1], 'weight' => $set[0], 'is_deleted' => $set[2] ?? false]);
    }
    $this->actingAs($user);

    $bench = collect(Livewire::test('pages.dashboard')->get('personalBests'))->firstWhere('name', 'Bench press');

    expect($bench)->toMatchArray(['e1rm' => 239.17, 'lbs' => 205.0, 'reps' => 5]);

    $this->get(route('dashboard'))->assertSee('239')->assertSee('205 × 5');
});

test('the upcoming workouts API includes each workout\'s target weight', function () {
    $rotation = travelToBenchDay();
    $user = User::factory()->create(['api_identifier' => 'max-id', 'api_token' => 'max-token']);
    TrainingMax::factory()->for($user)->create(['equipment' => '(Ben.) Bench press', 'one_rep_max_lbs' => 231]);

    $workouts = collect($this->getJson('/api/max-id/max-token/workouts')->assertOk()->json('upcomingWorkouts'));

    expect($workouts->firstWhere('equipment', '(Ben.) Bench press')['target_weight_lbs'])
        ->toEqual(OneRepMax::targetWeight(231, (float) $rotation->weight_percent))
        ->and($workouts->firstWhere('equipment', 'Press ups'))->toHaveKey('target_weight_lbs', null)
        ->and($workouts->firstWhere('equipment', 'Chest press'))->toHaveKey('target_weight_lbs', null);
});

test('users can enter, change and clear their own maxes', function () {
    $user = User::factory()->create();
    TrainingMax::factory()->for($user)->estimated()->create(['equipment' => '(Ben.) Deadlift', 'one_rep_max_lbs' => 330]);
    $this->actingAs($user);

    $page = Livewire::test('pages.settings.training-maxes');
    $rows = collect($page->get('maxes'));

    expect($rows->take(4)->pluck('equipment')->all())
        ->toBe(['(Ben.) Overhead press', '(Ben.) Bench press', '(Ben.) Squat', '(Ben.) Deadlift'])
        ->and($rows->firstWhere('equipment', '(Ben.) Deadlift')['lbs'])->toBe('330')
        ->and($rows->pluck('equipment'))->toContain('Leg press')
        ->and($rows->pluck('equipment'))->not->toContain('Plank');

    $page->set('maxes.1.lbs', '225')
        ->set('maxes.3.lbs', '')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('training-maxes-saved');

    expect($user->trainingMaxes()->pluck('one_rep_max_lbs', 'equipment')->all())->toEqual(['(Ben.) Bench press' => 225.0])
        ->and($user->trainingMaxes()->sole()->source)->toBe(TrainingMax::SOURCE_MANUAL);
});

test('saving without changes keeps an estimated max as estimated', function () {
    $user = User::factory()->create();
    TrainingMax::factory()->for($user)->estimated()->create(['equipment' => '(Ben.) Squat', 'one_rep_max_lbs' => 285.83]);
    $this->actingAs($user);

    Livewire::test('pages.settings.training-maxes')->call('save')->assertHasNoErrors();

    expect($user->trainingMaxes()->sole()->only('one_rep_max_lbs', 'source'))->toBe(['one_rep_max_lbs' => 285.83, 'source' => TrainingMax::SOURCE_ESTIMATED]);
});

test('maxes must be a sensible number', function (string $value) {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages.settings.training-maxes')
        ->set('maxes.0.lbs', $value)
        ->call('save')
        ->assertHasErrors(['maxes.0.lbs']);
})->with(['zero' => ['0'], 'too heavy' => ['2500'], 'not a number' => ['heavy']]);

test('users cannot see or change another user\'s maxes', function () {
    $other = TrainingMax::factory()->create(['equipment' => '(Ben.) Squat', 'one_rep_max_lbs' => 405]);
    $this->actingAs(User::factory()->create());

    $page = Livewire::test('pages.settings.training-maxes');

    expect(collect($page->get('maxes'))->firstWhere('equipment', '(Ben.) Squat')['lbs'])->toBe('');

    $page->set('maxes.2.lbs', '')->call('save');

    expect($other->fresh())->not->toBeNull()->one_rep_max_lbs->toBe(405.0);
});

test('guests cannot open the training maxes page', function () {
    $this->get(route('settings.training-maxes'))->assertRedirect(route('login'));
});
