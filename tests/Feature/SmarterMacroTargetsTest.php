<?php

use App\Models\BodyWeightGoal;
use App\Models\User;
use App\Models\UserDay;
use App\Services\HealthGuardrails;
use App\Services\MacroTargets;
use Illuminate\Support\Arr;
use Livewire\Livewire;

const MONDAY_TRAINING_DAY = '2026-12-14 12:00:00';

const TUESDAY_REST_DAY = '2026-12-15 12:00:00';

/**
 * @param  array<string, mixed>  $attributes
 */
function profiledUser(array $attributes = []): User
{
    return User::factory()->create([
        'fitness_goal' => 'Maintaining',
        'body_weight_lbs' => 176.4, // 80 kg
        'sex' => 'male',
        'height_cm' => 180,
        'birth_date' => now()->subYears(30)->subMonth(),
        'activity_level' => 'moderate',
        'api_identifier' => 'profile-id',
        'api_token' => 'profile-token',
        ...$attributes,
    ]);
}

test('a complete profile bases the targets on TDEE, on the page and in the API alike', function () {
    $this->travelTo(MONDAY_TRAINING_DAY);
    $user = profiledUser(['fitness_goal' => 'Cutting']);
    $this->actingAs($user);

    $targets = app(MacroTargets::class)->for($user);

    expect($targets['method'])->toBe(MacroTargets::METHOD_TDEE)
        ->and($targets['tdee'])->toEqual(2759.0)
        ->and($targets['calories'])->toEqual(2207.0)
        ->and($targets['goal_adjustment_percent'])->toBe(-20);

    $this->get(route('nutrition'))
        ->assertOk()
        ->assertSee('Based on your profile: TDEE 2,759 kcal − 20%')
        ->assertDontSee('Complete your profile');

    $response = $this->getJson('/api/profile-id/profile-token/macros')->assertOk();

    expect($response->json('macroGoals'))->toEqual(Arr::only(Livewire::test('pages.nutrition')->get('macroGoals'), ['carbs', 'protein', 'fat', 'calories']));
});

test('an incomplete profile keeps the simple formula and prompts to complete it', function () {
    $this->travelTo(MONDAY_TRAINING_DAY);
    $user = profiledUser(['body_weight_lbs' => 200, 'activity_level' => null]);
    $this->actingAs($user);

    $targets = app(MacroTargets::class)->for($user);

    expect($targets['method'])->toBe(MacroTargets::METHOD_SIMPLE)
        ->and($targets['protein'])->toEqual(200.0)
        ->and($targets['calories'])->toEqual(1996.0);

    $this->get(route('nutrition'))->assertOk()->assertSee('Complete your profile');
});

test('rest days in the user\'s schedule get rest-day targets', function () {
    $user = profiledUser();
    $this->actingAs($user);

    $this->travelTo(MONDAY_TRAINING_DAY);
    $trainingDay = app(MacroTargets::class)->for($user);
    $this->get(route('nutrition'))->assertOk()->assertDontSee('Rest-day targets');

    $this->travelTo(TUESDAY_REST_DAY);
    $restDay = app(MacroTargets::class)->for($user);
    $this->get(route('nutrition'))->assertOk()->assertSee('Rest-day targets');

    expect($trainingDay['is_rest_day'])->toBeFalse()
        ->and($restDay['is_rest_day'])->toBeTrue()
        ->and($restDay['carbs'])->toEqual(round($trainingDay['carbs'] * 0.85))
        ->and($restDay['protein'])->toEqual($trainingDay['protein'])
        ->and($restDay['calories'])->toBeLessThan($trainingDay['calories']);
});

test('a day the user has moved to a rest day gets rest-day targets', function () {
    $this->travelTo(MONDAY_TRAINING_DAY);
    $user = profiledUser();
    UserDay::factory()->for($user)->create(['day' => 'Monday', 'session' => null]);

    expect(app(MacroTargets::class)->for($user)['is_rest_day'])->toBeTrue();
});

test('rest-day targets are not applied when the user turns them off', function () {
    $this->travelTo(TUESDAY_REST_DAY);
    $user = profiledUser(['rest_day_targets' => false]);
    $this->actingAs($user);

    expect(app(MacroTargets::class)->for($user)['is_rest_day'])->toBeFalse();
    $this->get(route('nutrition'))->assertOk()->assertDontSee('Rest-day targets');
});

test('the profile settings save the detailed profile', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('settings.profile')
        ->set('sex', 'female')
        ->set('heightCm', 165)
        ->set('birthDate', '1990-05-01')
        ->set('activityLevel', 'light')
        ->set('restDayTargets', false)
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->sex)->toBe('female')
        ->and($user->height_cm)->toBe(165)
        ->and($user->birth_date->toDateString())->toBe('1990-05-01')
        ->and($user->activity_level)->toBe('light')
        ->and($user->rest_day_targets)->toBeFalse();
});

test('the profile settings reject an unknown activity level or an implausible height', function () {
    Livewire::actingAs(User::factory()->create())
        ->test('settings.profile')
        ->set('activityLevel', 'couch')
        ->set('heightCm', 20)
        ->call('updateProfileInformation')
        ->assertHasErrors(['activityLevel', 'heightCm']);
});

test('a calorie target under 1,500 kcal warns a man', function () {
    $this->travelTo(MONDAY_TRAINING_DAY);
    // 60 kg, 160 cm, 30 years, sedentary: TDEE 1,746 kcal, cutting to 1,397 kcal.
    $user = profiledUser(['fitness_goal' => 'Cutting', 'body_weight_lbs' => 132.3, 'height_cm' => 160, 'activity_level' => 'sedentary']);
    $this->actingAs($user);

    expect(app(HealthGuardrails::class)->warningsFor($user))->toHaveKey(HealthGuardrails::LOW_CALORIE_TARGET);
    $this->get(route('nutrition'))->assertOk()->assertSee('below 1,500 kcal');
});

test('a calorie target between 1,200 and 1,500 kcal does not warn a woman', function () {
    $this->travelTo(MONDAY_TRAINING_DAY);
    // 60 kg, 160 cm, 30 years, sedentary: TDEE 1,547 kcal, cutting to about 1,238 kcal.
    $user = profiledUser(['sex' => 'female', 'fitness_goal' => 'Cutting', 'body_weight_lbs' => 132.3, 'height_cm' => 160, 'activity_level' => 'sedentary']);

    expect(app(MacroTargets::class)->for($user)['calories'])->toBeGreaterThanOrEqual(1200)->toBeLessThan(1500)
        ->and(app(HealthGuardrails::class)->warningsFor($user))->not->toHaveKey(HealthGuardrails::LOW_CALORIE_TARGET);
});

test('a calorie target under 1,500 kcal warns when the sex is unknown', function () {
    $this->travelTo(MONDAY_TRAINING_DAY);
    $user = User::factory()->create(['fitness_goal' => 'Cutting', 'body_weight_lbs' => 150]);

    expect(app(HealthGuardrails::class)->warningsFor($user))->toHaveKey(HealthGuardrails::LOW_CALORIE_TARGET);
});

test('a milestone that means losing more than 1% of body weight a week warns, on the goals page too', function (float $milestoneLbs, bool $warns) {
    $this->travelTo(MONDAY_TRAINING_DAY);
    $user = profiledUser(['body_weight_lbs' => 200, 'activity_level' => 'very']);
    BodyWeightGoal::factory()->for($user)->create([
        'milestone_goal_weight' => $milestoneLbs,
        'milestone_date' => now()->addWeeks(7)->toDateString(),
    ]);
    $this->actingAs($user);

    expect(array_key_exists(HealthGuardrails::FAST_WEIGHT_LOSS, app(HealthGuardrails::class)->warningsFor($user)))->toBe($warns);

    $page = $this->get(route('weight.goals'))->assertOk();
    $warns ? $page->assertSee('of your body weight a week') : $page->assertDontSee('of your body weight a week');
})->with([
    'exactly 1% a week' => [186.0, false],
    'just over 1% a week' => [185.8, true],
]);

test('a milestone whose deficit takes calories under the minimum warns', function () {
    $this->travelTo(MONDAY_TRAINING_DAY);
    $user = profiledUser(['body_weight_lbs' => 200, 'activity_level' => 'sedentary']);
    BodyWeightGoal::factory()->for($user)->create([
        'milestone_goal_weight' => 190,
        'milestone_date' => now()->addWeeks(4)->toDateString(),
    ]);

    expect(app(HealthGuardrails::class)->warningsFor($user))->toHaveKey(HealthGuardrails::LOW_GOAL_CALORIES);
});

test('the nutrition and goals pages say it is not medical advice', function (string $route) {
    $this->actingAs(User::factory()->create());

    $this->get(route($route))->assertOk()->assertSee('Not medical advice.');
})->with(['nutrition', 'weight.goals']);
