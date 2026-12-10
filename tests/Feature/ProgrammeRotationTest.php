<?php

use App\Models\User;
use App\Services\UserSchedule;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('the rotation week continues across a year boundary', function () {
    $schedule = new UserSchedule(User::factory()->create(['programme_started_on' => '2026-12-14']));

    expect($schedule->rotationWeekFor(CarbonImmutable::parse('2026-12-14')))->toBe(1)
        ->and($schedule->rotationWeekFor(CarbonImmutable::parse('2026-12-21')))->toBe(2)
        ->and($schedule->rotationWeekFor(CarbonImmutable::parse('2026-12-28')))->toBe(3)
        ->and($schedule->rotationWeekFor(CarbonImmutable::parse('2027-01-03')))->toBe(3)
        ->and($schedule->rotationWeekFor(CarbonImmutable::parse('2027-01-04')))->toBe(1)
        ->and($schedule->rotationWeekFor(CarbonImmutable::parse('2027-01-11')))->toBe(2);
});

test('a programme started mid-week counts from that week\'s Monday', function () {
    $schedule = new UserSchedule(User::factory()->create(['programme_started_on' => '2026-07-09']));

    expect($schedule->rotationWeekFor(CarbonImmutable::parse('2026-07-06')))->toBe(1)
        ->and($schedule->rotationWeekFor(CarbonImmutable::parse('2026-07-12')))->toBe(1)
        ->and($schedule->rotationWeekFor(CarbonImmutable::parse('2026-07-13')))->toBe(2);
});

test('a user who registers this week is on week 1', function () {
    $this->travelTo(CarbonImmutable::parse('2026-07-08 10:00', 'Europe/London'));

    $this->post(route('register.store'), [
        'name' => 'New Lifter',
        'email' => 'new-lifter@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $user = User::where('email', 'new-lifter@example.com')->firstOrFail();

    expect($user->programme_started_on->toDateString())->toBe('2026-07-08')
        ->and((new UserSchedule($user))->rotationWeekFor(CarbonImmutable::parse('2026-07-08')))->toBe(1);
});

test('users without a start date count from the week they signed up', function () {
    $this->travelTo(CarbonImmutable::parse('2026-07-22 10:00', 'Europe/London'));
    $user = User::factory()->create(['programme_started_on' => null, 'created_at' => '2026-07-08 09:00:00']);

    expect((new UserSchedule($user))->rotationWeekFor(CarbonImmutable::parse('2026-07-22')))->toBe(3);
});

test('restarting the programme puts the user back on week 1', function () {
    $this->travelTo(CarbonImmutable::parse('2026-07-22 10:00', 'Europe/London'));
    $user = User::factory()->create(['programme_started_on' => '2026-07-13']);
    $this->actingAs($user);

    $schedule = Livewire::test('pages.schedule');

    expect($schedule->get('schedule')->rotationWeekFor(CarbonImmutable::parse('2026-07-22')))->toBe(2);

    $schedule->set('showRestartConfirmation', true)
        ->call('restartProgramme')
        ->assertSet('showRestartConfirmation', false)
        ->assertDispatched('celebrate');

    expect($user->fresh()->programme_started_on->toDateString())->toBe('2026-07-22')
        ->and(Livewire::test('pages.dashboard')->get('todaySchedule')['rotation']->week)->toBe(1);
});

test('the schedule page asks for confirmation before restarting', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('schedule'))
        ->assertOk()
        ->assertSee('Restart from week 1')
        ->assertSee('Restart the programme from week 1?');
});
