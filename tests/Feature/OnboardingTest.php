<?php

use App\Models\BodyWeight;
use App\Models\BodyWeightGoal;
use App\Models\User;
use Livewire\Livewire;

test('a newly registered user is sent to onboarding', function () {
    $this->post(route('register.store'), [
        'name' => 'New Lifter',
        'email' => 'new-lifter@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $user = User::where('email', 'new-lifter@example.com')->firstOrFail();
    expect($user->onboarded_at)->toBeNull();

    $this->get(route('dashboard'))->assertRedirect(route('onboarding'));
    $this->get(route('onboarding'))->assertOk()->assertSee('your goal?')->assertSee('Step 1 of');
});

test('existing users go straight to the dashboard', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))->assertOk()->assertDontSee('data-test="welcome-callout"', false);
    $this->get(route('onboarding'))->assertRedirect(route('dashboard'));
});

test('completing onboarding saves the goal, weight, first weigh-in and weight goal', function () {
    $user = User::factory()->notOnboarded()->create();
    $this->actingAs($user);
    $milestoneDate = now()->addMonths(2)->format('Y-m-d');

    Livewire::test('pages.onboarding')
        ->assertSet('step', 'goal')
        ->set('fitnessGoal', 'Cutting')
        ->call('next')
        ->assertHasNoErrors()
        ->assertSet('step', 'weight')
        ->set('bodyWeightLbs', 200)
        ->call('next')
        ->assertSet('step', 'weight-goal')
        ->set('endGoalWeight', 180)
        ->set('milestoneGoalWeight', 190)
        ->set('milestoneDate', $milestoneDate)
        ->call('next')
        ->assertSet('step', 'training')
        ->assertSee('Customise it later on Schedule')
        ->call('next')
        ->assertRedirect(route('dashboard'));

    $user->refresh();
    $goal = BodyWeightGoal::where('user_id', $user->id)->sole();

    expect($user->fitness_goal)->toBe('Cutting')
        ->and($user->body_weight_lbs)->toEqual(200)
        ->and($user->onboarded_at)->not->toBeNull()
        ->and(BodyWeight::where('user_id', $user->id)->pluck('weight_in_lbs')->all())->toEqual([200])
        ->and($goal->only('start_weight', 'end_goal_weight', 'milestone_goal_weight'))->toEqual(['start_weight' => 200, 'end_goal_weight' => 180, 'milestone_goal_weight' => 190])
        ->and($goal->milestone_date->format('Y-m-d'))->toBe($milestoneDate);
});

test('the weight goal step is left out when maintaining', function () {
    $this->actingAs(User::factory()->notOnboarded()->create());

    Livewire::test('pages.onboarding')
        ->set('fitnessGoal', 'Maintaining')
        ->call('next')
        ->set('bodyWeightLbs', 170)
        ->call('next')
        ->assertSet('step', 'training');
});

test('every step can be skipped, and back returns to the previous step', function () {
    $user = User::factory()->notOnboarded()->create();
    $this->actingAs($user);

    Livewire::test('pages.onboarding')
        ->call('skip')
        ->assertSet('step', 'weight')
        ->call('back')
        ->assertSet('step', 'goal')
        ->call('skip')
        ->call('skip')
        ->assertSet('step', 'weight-goal')
        ->call('skip')
        ->assertSet('step', 'training');

    expect($user->fresh()->fitness_goal)->toBeNull()
        ->and(BodyWeight::where('user_id', $user->id)->exists())->toBeFalse()
        ->and(BodyWeightGoal::where('user_id', $user->id)->exists())->toBeFalse();
});

test('skipping setup sets onboarded_at and lands on the dashboard', function () {
    $user = User::factory()->notOnboarded()->create();
    $this->actingAs($user);

    Livewire::test('pages.onboarding')
        ->call('finish')
        ->assertRedirect(route('dashboard'));

    expect($user->fresh()->onboarded_at)->not->toBeNull();

    $this->get(route('dashboard'))->assertOk();
});

test('the dashboard welcomes the user after onboarding', function () {
    $this->actingAs(User::factory()->create());

    $this->withSession(['onboarded' => true])
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="welcome-callout"', false)
        ->assertSee('Welcome aboard');
});

test('each step validates its answers', function (string $step, array $values, array $errors) {
    $this->actingAs(User::factory()->notOnboarded()->create(['fitness_goal' => 'Bulking', 'body_weight_lbs' => 160]));

    $component = Livewire::test('pages.onboarding')->set('step', $step);

    foreach ($values as $property => $value) {
        $component->set($property, $value);
    }

    $component->call('next')->assertHasErrors($errors)->assertSet('step', $step);
})->with([
    'no goal chosen' => ['goal', ['fitnessGoal' => ''], ['fitnessGoal' => 'required']],
    'unknown goal' => ['goal', ['fitnessGoal' => 'Shredding'], ['fitnessGoal' => 'in']],
    'no weight' => ['weight', ['bodyWeightLbs' => null], ['bodyWeightLbs' => 'required']],
    'misplaced decimal' => ['weight', ['bodyWeightLbs' => 18.5], ['bodyWeightLbs' => 'min']],
    'goal weights missing' => ['weight-goal', ['endGoalWeight' => null, 'milestoneGoalWeight' => null], ['endGoalWeight' => 'required', 'milestoneGoalWeight' => 'required']],
    'milestone in the past' => ['weight-goal', ['endGoalWeight' => 180, 'milestoneGoalWeight' => 170, 'milestoneDate' => '2020-01-01'], ['milestoneDate' => 'after']],
]);
