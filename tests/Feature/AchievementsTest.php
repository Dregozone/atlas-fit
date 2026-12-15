<?php

use App\Models\BodyWeight;
use App\Models\BodyWeightGoal;
use App\Models\CompletedWorkout;
use App\Models\User;
use App\Services\AchievementProgress;
use Livewire\Livewire;

/**
 * Log one set for the user at the given UTC moment.
 */
function trainOn(User $user, string $moment, string $equipment = '(Ben.) Squat', float $weight = 100, bool $isDeleted = false): void
{
    test()->travelTo($moment);

    CompletedWorkout::create([
        'user_id' => $user->id,
        'equipment' => $equipment,
        'sets' => 3,
        'reps' => 5,
        'weight' => $weight,
        'is_deleted' => $isDeleted,
    ]);

    test()->travelBack();
}

function achievementProgress(User $user, string $name): object
{
    return app(AchievementProgress::class)->for($user)->firstWhere('name', $name);
}

test('beginner lift tiers unlock from the heaviest weight logged', function () {
    $user = User::factory()->create();
    trainOn($user, '2026-12-01 10:00', '(Ben.) Bench press', 95);

    expect(achievementProgress($user, 'Bench press 95lb')->unlocked)->toBeTrue()
        ->and(achievementProgress($user, 'Bench press 135lb (1 plate)'))
        ->unlocked->toBeFalse()
        ->percent->toBe(70);
});

test('sessions count distinct training days of the user\'s own non-deleted workouts', function () {
    $user = User::factory()->create(['timezone' => 'Europe/London']);
    trainOn($user, '2026-12-01 09:00');
    trainOn($user, '2026-12-01 18:00', '(Ben.) Deadlift');
    trainOn($user, '2026-12-02 09:00');
    trainOn($user, '2026-12-03 09:00', isDeleted: true);
    trainOn(User::factory()->create(), '2026-12-04 09:00');

    $tenSessions = achievementProgress($user, '10 sessions');

    expect(achievementProgress($user, 'First workout')->unlocked)->toBeTrue()
        ->and($tenSessions)
        ->current->toEqual(2)
        ->unlocked->toBeFalse()
        ->percent->toBe(20);
});

test('training days follow the user\'s timezone', function () {
    $user = User::factory()->create(['timezone' => 'America/New_York']);
    trainOn($user, '2026-12-02 02:00');
    trainOn($user, '2026-12-01 20:00');

    expect(achievementProgress($user, '10 sessions')->current)->toEqual(1);
});

test('the streak unlocks after 4 weeks in a row with at least 3 training days', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);
    foreach (['2026-11-02', '2026-11-09', '2026-11-16', '2026-11-23'] as $monday) {
        foreach ([0, 2, 4] as $offset) {
            trainOn($user, date('Y-m-d 09:00', strtotime("{$monday} +{$offset} days")));
        }
    }

    expect(achievementProgress($user, '4-week streak'))
        ->current->toEqual(4)
        ->unlocked->toBeTrue();
});

test('a week with fewer than 3 training days breaks the streak', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);
    foreach (['2026-11-02', '2026-11-09', '2026-11-23', '2026-11-30'] as $monday) {
        foreach ([0, 2, 4] as $offset) {
            trainOn($user, date('Y-m-d 09:00', strtotime("{$monday} +{$offset} days")));
        }
    }
    trainOn($user, '2026-11-16 09:00');
    trainOn($user, '2026-11-17 09:00', isDeleted: true);
    trainOn($user, '2026-11-18 09:00', isDeleted: true);

    expect(achievementProgress($user, '4-week streak'))
        ->current->toEqual(2)
        ->unlocked->toBeFalse()
        ->percent->toBe(50);
});

test('the first weigh-in achievement counts only the user\'s own weigh-ins', function () {
    $user = User::factory()->create();
    BodyWeight::create(['user_id' => User::factory()->create()->id, 'weight_in_lbs' => 180]);

    expect(achievementProgress($user, 'First weigh-in')->unlocked)->toBeFalse();

    BodyWeight::create(['user_id' => $user->id, 'weight_in_lbs' => 180]);

    expect(achievementProgress($user, 'First weigh-in')->unlocked)->toBeTrue();
});

test('goal weight achievements track the best weigh-in towards a weight loss goal', function () {
    $user = User::factory()->create();
    BodyWeightGoal::create(['user_id' => $user->id, 'start_weight' => 200, 'milestone_goal_weight' => 190, 'milestone_date' => '2027-01-01', 'end_goal_weight' => 180]);
    BodyWeight::create(['user_id' => $user->id, 'weight_in_lbs' => 198]);
    BodyWeight::create(['user_id' => $user->id, 'weight_in_lbs' => 189]);
    BodyWeight::create(['user_id' => $user->id, 'weight_in_lbs' => 191]);
    BodyWeight::create(['user_id' => User::factory()->create()->id, 'weight_in_lbs' => 150]);

    expect(achievementProgress($user, 'Milestone reached'))->unlocked->toBeTrue()
        ->and(achievementProgress($user, 'End goal reached'))
        ->unlocked->toBeFalse()
        ->current->toEqual(189)
        ->percent->toBe(55);
});

test('goal weight achievements work for a weight gain goal', function () {
    $user = User::factory()->create();
    BodyWeightGoal::create(['user_id' => $user->id, 'start_weight' => 150, 'milestone_goal_weight' => 155, 'milestone_date' => '2027-01-01', 'end_goal_weight' => 170]);
    BodyWeight::create(['user_id' => $user->id, 'weight_in_lbs' => 156]);

    expect(achievementProgress($user, 'Milestone reached')->unlocked)->toBeTrue()
        ->and(achievementProgress($user, 'End goal reached'))
        ->unlocked->toBeFalse()
        ->percent->toBe(30);
});

test('goal weight achievements are not started without a goal', function () {
    $user = User::factory()->create();
    BodyWeight::create(['user_id' => $user->id, 'weight_in_lbs' => 150]);

    expect(achievementProgress($user, 'End goal reached'))
        ->unlocked->toBeFalse()
        ->not_started->toBeTrue();
});

test('achievements are sorted by closest to unlocking with unlocked ones last', function () {
    $user = User::factory()->create();
    trainOn($user, '2026-12-01 10:00', '(Ben.) Bench press', 215);

    $achievements = app(AchievementProgress::class)->for($user);

    expect($achievements->first()->name)->toBe('Bench press 225lb (2 plates)')
        ->and($achievements->last()->unlocked)->toBeTrue()
        ->and($achievements->pluck('percent')->takeWhile(fn ($percent, $index) => ! $achievements[$index]->unlocked)->values()->all())
        ->toBe($achievements->where('unlocked', false)->pluck('percent')->sortDesc()->values()->all());
});

test('the gallery lists every achievement with the user\'s progress', function () {
    $user = User::factory()->create();
    trainOn($user, '2026-12-01 10:00', '(Ben.) Bench press', 185);
    $this->actingAs($user);

    $response = $this->get(route('achievements'));

    $response->assertOk()
        ->assertSee('Your best: 185 / 225 lbs (82%)')
        ->assertSee('1 / 10 training days (10%)')
        ->assertSee('Set a body weight goal to start')
        ->assertSee('4-week streak');
});

test('the gallery requires sign in', function () {
    $this->get(route('achievements'))->assertRedirect(route('login'));
});

test('the dashboard links to the gallery', function () {
    $this->actingAs(User::factory()->create(['onboarded_at' => now()]));

    $this->get(route('dashboard'))->assertOk()->assertSee(route('achievements'));
});

test('logging a workout that unlocks an achievement celebrates it', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages.workouts')
        ->set('equipment', '(Ben.) Squat')
        ->set('sets', 3)
        ->set('reps', 5)
        ->set('weight', 45)
        ->call('logWorkout')
        ->assertDispatched('celebrate', message: 'Achievement unlocked: First workout!', big: true);
});

test('logging a workout that unlocks nothing new does not celebrate an achievement', function () {
    $user = User::factory()->create();
    trainOn($user, now()->subDay()->toDateTimeString(), '(Ben.) Squat', 45);
    $this->actingAs($user);

    Livewire::test('pages.workouts')
        ->set('equipment', '(Ben.) Squat')
        ->set('sets', 3)
        ->set('reps', 5)
        ->set('weight', 45)
        ->call('logWorkout')
        ->assertNotDispatched('celebrate', message: 'Achievement unlocked: First workout!', big: true);
});

test('logging a weigh-in that unlocks an achievement celebrates it', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages.weight-tracking')
        ->set('weightInLbs', 180)
        ->call('logWeight')
        ->assertDispatched('celebrate', message: 'Achievement unlocked: First weigh-in!', big: true);
});
