<?php

use App\Livewire\Settings\Profile;
use App\Models\BodyWeight;
use App\Models\Consumed;
use App\Models\MealItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('a meal logged at 00:30 BST counts towards that day\'s diary and totals', function () {
    // 00:30 on 8 July in London is 23:30 on 7 July in UTC.
    $this->travelTo(CarbonImmutable::parse('2026-07-08 00:45', 'Europe/London'));
    $user = User::factory()->create(['timezone' => 'Europe/London', 'body_weight_lbs' => 180, 'fitness_goal' => 'Maintaining']);
    $mealItem = MealItem::create(['name' => 'Late Porridge', 'carbs' => 30, 'protein' => 5, 'fat' => 3, 'calories' => 167]);

    $entry = Consumed::create(['user_id' => $user->id, 'meal_item_id' => $mealItem->id, 'quantity' => 1]);
    $entry->forceFill(['created_at' => CarbonImmutable::parse('2026-07-08 00:30', 'Europe/London')->utc()])->save();

    $this->actingAs($user);
    $nutrition = Livewire::test('pages.nutrition');

    expect($nutrition->get('todayConsumed')->pluck('name')->all())->toBe(['Late Porridge'])
        ->and((float) $nutrition->get('todayTotals')->carbs)->toBe(30.0)
        ->and((float) Livewire::test('pages.dashboard')->get('macrosUsedToday')->calories)->toBe(167.0);
});

test('food logged the evening before is not in today\'s diary', function () {
    $this->travelTo(CarbonImmutable::parse('2026-07-08 00:45', 'Europe/London'));
    $user = User::factory()->create(['timezone' => 'Europe/London']);
    $mealItem = MealItem::create(['name' => 'Supper', 'carbs' => 30, 'protein' => 5, 'fat' => 3, 'calories' => 167]);

    $entry = Consumed::create(['user_id' => $user->id, 'meal_item_id' => $mealItem->id, 'quantity' => 1]);
    $entry->forceFill(['created_at' => CarbonImmutable::parse('2026-07-07 23:50', 'Europe/London')->utc()])->save();

    $this->actingAs($user);

    expect(Livewire::test('pages.nutrition')->get('todayConsumed'))->toBeEmpty();
});

test('removing a food only removes it from the user\'s current local day', function () {
    $this->travelTo(CarbonImmutable::parse('2026-07-08 09:00', 'Europe/London'));
    $user = User::factory()->create(['timezone' => 'Europe/London']);
    $mealItem = MealItem::create(['name' => 'Oats', 'carbs' => 30, 'protein' => 5, 'fat' => 3, 'calories' => 167]);

    $yesterday = Consumed::create(['user_id' => $user->id, 'meal_item_id' => $mealItem->id, 'quantity' => 1]);
    $yesterday->forceFill(['created_at' => CarbonImmutable::parse('2026-07-07 23:50', 'Europe/London')->utc()])->save();
    Consumed::create(['user_id' => $user->id, 'meal_item_id' => $mealItem->id, 'quantity' => 1]);

    $this->actingAs($user);
    Livewire::test('pages.nutrition')->call('removeConsumed', $mealItem->id);

    expect(Consumed::where('user_id', $user->id)->pluck('id')->all())->toBe([$yesterday->id]);
});

test('today\'s workout follows the user\'s timezone', function () {
    // 20:00 UTC on Monday 6 July is 08:00 on Tuesday 7 July in Auckland. Tuesdays are seeded as rest days.
    $this->travelTo(CarbonImmutable::parse('2026-07-06 20:00', 'UTC'));

    $this->actingAs(User::factory()->create(['timezone' => 'Pacific/Auckland']));
    $auckland = Livewire::test('pages.dashboard');

    expect($auckland->get('todaySchedule')['day'])->toBe('Tuesday')
        ->and($auckland->get('todaySchedule')['is_rest_day'])->toBeTrue()
        ->and($auckland->get('tomorrowSchedule')['day'])->toBe('Wednesday');

    $this->actingAs(User::factory()->create(['timezone' => 'Europe/London']));

    expect(Livewire::test('pages.dashboard')->get('todaySchedule')['day'])->toBe('Monday');
});

test('users without a timezone use Europe/London', function () {
    // 23:30 UTC on Monday 6 July is 00:30 on Tuesday in London (BST).
    $this->travelTo(CarbonImmutable::parse('2026-07-06 23:30', 'UTC'));
    $this->actingAs(User::factory()->create(['timezone' => null]));

    expect(Livewire::test('pages.dashboard')->get('todaySchedule')['day'])->toBe('Tuesday');
});

test('weigh-ins are grouped by the user\'s local day', function () {
    $this->travelTo(CarbonImmutable::parse('2026-07-09 12:00', 'Europe/London'));
    $user = User::factory()->create(['timezone' => 'Europe/London']);

    $weighIn = BodyWeight::create(['user_id' => $user->id, 'weight_in_lbs' => 180]);
    $weighIn->forceFill(['created_at' => CarbonImmutable::parse('2026-07-08 00:30', 'Europe/London')->utc()])->save();

    $this->actingAs($user);

    expect(Livewire::test('pages.weight-tracking')->get('dailyWeights')->pluck('date')->all())->toBe(['2026-07-08']);
});

test('the API uses the same day and rotation as the dashboard', function () {
    // Wednesday 8 July 2026, 00:30 in London: Wednesday is session "b".
    $this->travelTo(CarbonImmutable::parse('2026-07-07 23:30', 'UTC'));
    $user = User::factory()->create([
        'timezone' => 'Europe/London',
        'programme_started_on' => '2026-06-29',
        'api_identifier' => 'tz-id',
        'api_token' => 'tz-token',
    ]);
    $this->actingAs($user);

    $today = Livewire::test('pages.dashboard')->get('todaySchedule');
    $response = $this->getJson('/api/tz-id/tz-token/workouts')->assertOk();

    expect($today['day'])->toBe('Wednesday')
        ->and($today['rotation']->week)->toBe(2)
        ->and($response->json('rotation.week'))->toBe($today['rotation']->week)
        ->and($response->json('upcomingWorkouts'))->not->toBeEmpty();
});

test('the timezone can be changed on the profile page', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->assertSet('timezone', 'Europe/London')
        ->set('timezone', 'America/New_York')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($user->fresh()->timezone)->toBe('America/New_York');
});

test('an unknown timezone is rejected', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->set('timezone', 'Mars/Olympus_Mons')
        ->call('updateProfileInformation')
        ->assertHasErrors(['timezone']);

    expect($user->fresh()->timezone)->toBeNull();
});
