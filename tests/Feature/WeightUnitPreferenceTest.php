<?php

use App\Livewire\Settings\Profile;
use App\Models\BodyWeight;
use App\Models\BodyWeightGoal;
use App\Models\CompletedWorkout;
use App\Models\User;
use Livewire\Livewire;

test('a kg user logs 100 kg: it is stored in lbs and shown in kg', function () {
    $user = User::factory()->create(['weight_unit' => 'kg']);
    $this->actingAs($user);

    Livewire::test('pages.workouts')
        ->set('equipment', '(Ben.) Squat')
        ->set('weight', 100)
        ->call('logWorkout')
        ->assertHasNoErrors()
        ->assertSee('100 kg');

    expect(CompletedWorkout::where('user_id', $user->id)->sole()->weight)->toEqualWithDelta(220.46, 0.001);
});

test('kg users get kg plate buttons and limits', function () {
    $this->actingAs(User::factory()->create(['weight_unit' => 'kg']));

    $this->get(route('workouts'))
        ->assertOk()
        ->assertSee('Weight (kg)')
        ->assertSee('+20 × 2')
        ->assertSee('+1.25 × 2')
        ->assertDontSee('+45 × 2');

    Livewire::test('pages.workouts')
        ->set('equipment', '(Ben.) Squat')
        ->set('weight', 1000)
        ->call('logWorkout')
        ->assertHasErrors(['weight' => 'max']);
});

test('a lbs user sees no change', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    expect($user->fresh()->weight_unit)->toBe('lbs');

    $this->get(route('workouts'))->assertSee('Weight (lbs)')->assertSee('+45 × 2');

    Livewire::test('pages.workouts')
        ->set('equipment', '(Ben.) Squat')
        ->set('weight', 185)
        ->call('logWorkout')
        ->assertSee('185 lbs');

    expect(CompletedWorkout::where('user_id', $user->id)->sole()->weight)->toEqual(185.0);
});

test('weigh-ins round-trip in kg', function () {
    $user = User::factory()->create(['weight_unit' => 'kg']);
    $this->actingAs($user);

    $page = Livewire::test('pages.weight-tracking')
        ->set('weightInLbs', 84.2)
        ->call('logWeight')
        ->assertHasNoErrors()
        ->assertSee('84.2 kg');

    $entry = BodyWeight::where('user_id', $user->id)->sole();
    expect($entry->weight_in_lbs)->toEqualWithDelta(185.63, 0.001);

    $page->call('editWeight', $entry->id)
        ->assertSet('editWeightInLbs', 84.2)
        ->set('editWeightInLbs', 83.5)
        ->call('updateWeight')
        ->assertHasNoErrors();

    expect($entry->fresh()->weight_in_lbs)->toEqualWithDelta(184.09, 0.001);
});

test('weigh-in limits and messages use the user\'s unit', function () {
    $this->actingAs(User::factory()->create(['weight_unit' => 'kg']));

    Livewire::test('pages.weight-tracking')
        ->set('weightInLbs', 300)
        ->call('logWeight')
        ->assertHasErrors(['weightInLbs' => 'max'])
        ->assertSee('kg. Check for a misplaced decimal point.');
});

test('the last weigh-in check compares in the user\'s unit', function () {
    $user = User::factory()->create(['weight_unit' => 'kg']);
    BodyWeight::create(['user_id' => $user->id, 'weight_in_lbs' => 220.46]);
    $this->actingAs($user);

    Livewire::test('pages.weight-tracking')
        ->set('weightInLbs', 107)
        ->call('logWeight')
        ->assertSet('showWeightConfirmation', true)
        ->assertSet('weightConfirmationMessage', fn (string $message) => str_contains($message, 'last weigh-in of 100 kg'));
});

test('body-weight goals round-trip in kg', function () {
    $user = User::factory()->create(['weight_unit' => 'kg']);
    $this->actingAs($user);

    Livewire::test('pages.body-weight-goals')
        ->set('startWeight', 90)
        ->set('endGoalWeight', 75)
        ->set('milestoneGoalWeight', 82.5)
        ->set('milestoneDate', now()->addMonth()->format('Y-m-d'))
        ->call('saveGoals')
        ->assertHasNoErrors();

    $goal = BodyWeightGoal::where('user_id', $user->id)->sole();
    expect($goal->start_weight)->toEqualWithDelta(198.42, 0.001)
        ->and($goal->end_goal_weight)->toEqualWithDelta(165.35, 0.001)
        ->and($goal->milestone_goal_weight)->toEqualWithDelta(181.88, 0.001);

    Livewire::test('pages.body-weight-goals')
        ->assertSet('startWeight', 90.0)
        ->assertSet('endGoalWeight', 75.0)
        ->assertSet('milestoneGoalWeight', 82.5)
        ->assertSee('Start Weight (kg)');

    $this->get(route('weight'))->assertSee('Start weight (kg)')->assertSee('82.5');
});

test('the unit can be changed and saved on the profile page', function () {
    $user = User::factory()->create(['body_weight_lbs' => 220.46]);
    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->assertSet('weightUnit', 'lbs')
        ->assertSet('bodyWeightLbs', 220.5)
        ->set('weightUnit', 'kg')
        ->assertSet('bodyWeightLbs', 100.0)
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    $user->refresh();
    expect($user->weight_unit)->toBe('kg')
        ->and($user->body_weight_lbs)->toEqualWithDelta(220.46, 0.001);

    Livewire::test(Profile::class)->assertSet('weightUnit', 'kg')->assertSet('bodyWeightLbs', 100.0);
});

test('an unknown unit is rejected', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->set('weightUnit', 'stone')
        ->call('updateProfileInformation')
        ->assertHasErrors(['weightUnit']);

    expect($user->fresh()->weight_unit)->toBe('lbs');
});

test('dashboard personal bests and achievements are shown in kg', function () {
    $user = User::factory()->create(['weight_unit' => 'kg']);
    CompletedWorkout::create(['user_id' => $user->id, 'equipment' => '(Ben.) Bench press', 'sets' => 5, 'reps' => 5, 'weight' => 220.46, 'is_deleted' => false]);
    $this->actingAs($user);

    $this->get(route('dashboard'))
        ->assertOk()
        // Personal bests are the best estimated 1RM: 100 kg x 5 is about 117 kg.
        ->assertSee('117 <span class="text-sm font-medium text-zinc-500 dark:text-zinc-400">kg</span>', false)
        ->assertSee('100 × 5')
        ->assertSee('100 / 102.1 kg');
});

test('the API reports the user\'s unit and keeps lbs fields', function () {
    User::factory()->create([
        'weight_unit' => 'kg',
        'body_weight_lbs' => 185,
        'fitness_goal' => 'Maintaining',
        'api_identifier' => 'unit-id',
        'api_token' => 'unit-token',
    ]);

    $this->getJson('/api/unit-id/unit-token/macros')
        ->assertOk()
        ->assertJsonPath('unit', 'kg')
        ->assertJsonStructure(['consumedToday', 'macroGoals', 'user']);
});
