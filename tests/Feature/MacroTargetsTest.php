<?php

use App\Models\BodyWeight;
use App\Models\User;
use App\Services\MacroTargets;
use Illuminate\Support\Arr;
use Livewire\Livewire;

function weighIn(User $user, float $lbs, string $when): BodyWeight
{
    $weighIn = BodyWeight::create(['user_id' => $user->id, 'weight_in_lbs' => $lbs]);
    $weighIn->forceFill(['created_at' => now()->modify($when)])->save();

    return $weighIn;
}

beforeEach(function () {
    $this->user = User::factory()->create([
        'body_weight_lbs' => 200,
        'fitness_goal' => 'Maintaining',
        'api_identifier' => 'macro-id',
        'api_token' => 'macro-token',
    ]);
});

test('macros use the average of the weigh-ins in the last 7 days', function () {
    weighIn($this->user, 190, '-20 days');
    weighIn($this->user, 184, '-6 days');
    weighIn($this->user, 181, '-1 day');

    $targets = app(MacroTargets::class)->for($this->user);

    expect($targets['weight_lbs'])->toBe(182.5)
        ->and($targets['weight_source'])->toBe(MacroTargets::SOURCE_AVERAGE)
        ->and($targets['protein'])->toEqual(183.0);
});

test('macros use the latest weigh-in when none are from the last 7 days', function () {
    weighIn($this->user, 195, '-30 days');
    weighIn($this->user, 190, '-10 days');

    $targets = app(MacroTargets::class)->for($this->user);

    expect($targets['weight_lbs'])->toBe(190.0)
        ->and($targets['weight_source'])->toBe(MacroTargets::SOURCE_LATEST);
});

test('macros use the profile weight when there are no weigh-ins', function () {
    $targets = app(MacroTargets::class)->for($this->user);

    expect($targets['weight_lbs'])->toBe(200.0)
        ->and($targets['weight_source'])->toBe(MacroTargets::SOURCE_PROFILE);
});

test('another user\'s weigh-ins are ignored', function () {
    weighIn(User::factory()->create(), 150, '-1 day');

    expect(app(MacroTargets::class)->for($this->user)['weight_lbs'])->toBe(200.0);
});

test('a user without a profile weight or weigh-ins still sees the profile prompt', function () {
    $this->actingAs(User::factory()->create(['fitness_goal' => 'Cutting', 'body_weight_lbs' => null]));

    $this->get(route('dashboard'))->assertOk()->assertSee('Set your profile goals');
});

test('weigh-ins alone are enough for macro targets once a goal is set', function () {
    $user = User::factory()->create(['fitness_goal' => 'Cutting', 'body_weight_lbs' => null]);
    weighIn($user, 180, '-1 day');
    $this->actingAs($user);

    $this->get(route('dashboard'))->assertOk()->assertDontSee('Set your profile goals');
});

test('the nutrition page says where the targets come from', function () {
    weighIn($this->user, 182.4, '-2 days');
    $this->actingAs($this->user);

    $this->get(route('nutrition'))
        ->assertOk()
        ->assertSee('Based on 182.4 lbs')
        ->assertSee('7-day average of your weigh-ins')
        ->assertSee(route('weight'));
});

test('the API returns the same targets as the nutrition page', function () {
    weighIn($this->user, 176, '-3 days');
    $this->actingAs($this->user);

    $pageGoals = Livewire::test('pages.nutrition')->get('macroGoals');

    $response = $this->getJson('/api/macro-id/macro-token/macros')->assertOk();

    expect($response->json('macroGoals'))->toEqual(Arr::only($pageGoals, ['carbs', 'protein', 'fat', 'calories']))
        ->and($response->json('basedOn'))->toEqual(['weight_lbs' => 176, 'source' => 'average']);
});
