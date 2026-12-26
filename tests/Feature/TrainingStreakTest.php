<?php

use App\Models\CompletedWorkout;
use App\Models\Programme;
use App\Models\User;
use App\Models\UserDay;
use App\Services\TrainingStreak;
use Carbon\CarbonImmutable;

/** A Wednesday: this week starts on Monday 14 December, last week on the 7th. */
const STREAK_NOW = '2026-12-16 12:00:00';

/**
 * Logs a workout for the user at each of the given local times.
 */
function trainAt(User $user, string ...$times): void
{
    foreach ($times as $time) {
        CompletedWorkout::factory()->for($user)->create([
            'created_at' => CarbonImmutable::parse($time, $user->timezone ?? 'Europe/London')->utc(),
        ]);
    }
}

test('a user who has not trained has no streak', function () {
    $this->travelTo(STREAK_NOW);

    // Atlas Classic, the default programme, plans three sessions a week.
    expect(app(TrainingStreak::class)->for(User::factory()->create()))
        ->toBe(['weeks' => 0, 'completed' => 0, 'planned' => 3, 'required' => 3]);
});

test('rest days and an unfinished current week do not break the streak', function () {
    $this->travelTo(STREAK_NOW);
    $user = User::factory()->create();
    trainAt($user, '2026-11-30 18:00', '2026-12-02 18:00', '2026-12-04 18:00');
    trainAt($user, '2026-12-07 18:00', '2026-12-09 18:00', '2026-12-11 18:00');
    trainAt($user, '2026-12-14 18:00');

    expect(app(TrainingStreak::class)->for($user))->toMatchArray(['weeks' => 2, 'completed' => 1]);
});

test('the current week joins the streak once it has enough sessions', function () {
    $this->travelTo(STREAK_NOW);
    $user = User::factory()->create();
    trainAt($user, '2026-12-07 18:00', '2026-12-09 18:00', '2026-12-11 18:00');
    trainAt($user, '2026-12-14 18:00', '2026-12-15 18:00', '2026-12-16 08:00');

    expect(app(TrainingStreak::class)->for($user))->toMatchArray(['weeks' => 2, 'completed' => 3]);
});

test('a week without enough sessions breaks the streak', function () {
    $this->travelTo(STREAK_NOW);
    $user = User::factory()->create();
    trainAt($user, '2026-11-23 18:00', '2026-11-25 18:00', '2026-11-27 18:00');
    trainAt($user, '2026-11-30 18:00', '2026-12-02 18:00');
    trainAt($user, '2026-12-07 18:00', '2026-12-09 18:00', '2026-12-11 18:00');

    expect(app(TrainingStreak::class)->for($user)['weeks'])->toBe(1);
});

test('several exercises on one day are one session, and deleted or other users\' workouts are none', function () {
    $this->travelTo(STREAK_NOW);
    $user = User::factory()->create();
    trainAt($user, '2026-12-14 18:00', '2026-12-14 18:20', '2026-12-14 18:40');
    CompletedWorkout::factory()->for($user)->deleted()->create(['created_at' => '2026-12-15 18:00:00']);
    CompletedWorkout::factory()->create(['created_at' => '2026-12-15 18:00:00']);

    expect(app(TrainingStreak::class)->for($user))->toMatchArray(['weeks' => 0, 'completed' => 1]);
});

test('weeks start on Monday in the user\'s timezone', function () {
    $this->travelTo(STREAK_NOW);
    $user = User::factory()->create(['timezone' => 'Pacific/Auckland']);
    trainAt($user, '2026-12-07 18:00', '2026-12-09 18:00');
    // Late on Sunday in Auckland belongs to last week; early on Monday is still Sunday in UTC.
    trainAt($user, '2026-12-13 23:30', '2026-12-14 00:30');

    expect(app(TrainingStreak::class)->for($user))->toMatchArray(['weeks' => 1, 'completed' => 1]);
});

test('a streak carries on across a clock change', function () {
    // The clocks went back in London on Sunday 25 October 2026.
    $this->travelTo('2026-11-04 12:00:00');
    $user = User::factory()->create(['timezone' => 'Europe/London']);
    trainAt($user, '2026-10-19 00:10', '2026-10-21 18:00', '2026-10-25 23:50');
    trainAt($user, '2026-10-26 00:10', '2026-10-28 18:00', '2026-11-01 23:50');

    expect(app(TrainingStreak::class)->for($user)['weeks'])->toBe(2);
});

test('the sessions a week needs follow the user\'s own schedule, up to three', function (string $programme, array $restDays, int $planned, int $required) {
    $user = User::factory()->create(['programme_id' => Programme::where('slug', $programme)->value('id')]);

    foreach ($restDays as $day) {
        UserDay::factory()->for($user)->create(['day' => $day, 'session' => null]);
    }

    expect(app(TrainingStreak::class)->for($user))->toMatchArray(['planned' => $planned, 'required' => $required]);
})->with([
    'four planned days need three' => ['upper-lower', [], 4, 3],
    'two planned days need two' => ['beginner-full-body', ['Friday'], 2, 2],
    'a week of rest days still needs one' => ['beginner-full-body', ['Monday', 'Wednesday', 'Friday'], 0, 1],
]);

test('the dashboard shows the streak and this week\'s progress', function () {
    $this->travelTo(STREAK_NOW);
    $user = User::factory()->create(['programme_id' => Programme::where('slug', 'upper-lower')->value('id')]);
    trainAt($user, '2026-12-07 18:00', '2026-12-08 18:00', '2026-12-10 18:00');
    trainAt($user, '2026-12-14 18:00', '2026-12-15 18:00');

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('1-week training streak')
        ->assertSee('2 of 4 sessions this week')
        ->assertSee('1 more session this week to keep your streak going.');
});

test('the dashboard invites a user without a streak to start one', function () {
    $this->travelTo(STREAK_NOW);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Start a training streak')
        ->assertSee('0 of 3 sessions this week')
        ->assertSee('3 more sessions this week to start your streak.');
});
