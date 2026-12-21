<?php

use App\Models\Programme;
use App\Models\Rotation;
use App\Models\User;
use App\Models\UserDay;
use App\Models\Workout;
use App\Services\UserSchedule;
use Livewire\Livewire;

/** Tuesday is a rest day in Atlas Classic and "Legs A & Core A" (session b) in Upper/Lower. */
const PROGRAMME_TUESDAY = '2026-12-15 09:00:00';

function upperLower(): Programme
{
    return Programme::where('slug', 'upper-lower')->sole();
}

test('users without a programme follow Atlas Classic exactly as before', function () {
    $this->travelTo('2026-12-14 09:00:00');
    $user = User::factory()->create(['programme_id' => null]);
    $schedule = new UserSchedule($user);

    expect($schedule->programme()->slug)->toBe('atlas-classic')
        ->and($schedule->programme()->is_default)->toBeTrue()
        ->and($schedule->sessionFor('Monday')->primary_muscle_group)->toBe('Chest')
        ->and($schedule->sessionKeyFor('Tuesday'))->toBeNull()
        ->and($schedule->includedWorkoutsFor('Chest')->pluck('equipment')->all())->toBe(['Pec fly', 'Chest press', 'Close chest squeeze', '(Ben.) Bench press', 'Press ups'])
        ->and($schedule->rotations()->pluck('program')->values()->all())->toBe(['Heavy', 'Volume', 'Contraction']);
});

test('the seeded programmes have the promised weekly shape', function (string $slug, int $daysPerWeek, array $trainingDays) {
    $user = User::factory()->create(['programme_id' => Programme::where('slug', $slug)->value('id')]);
    $schedule = new UserSchedule($user);

    $scheduledDays = collect(UserSchedule::WEEKDAYS)->filter(fn (string $day) => $schedule->sessionKeyFor($day) !== null)->values()->all();

    expect($schedule->programme()->days_per_week)->toBe($daysPerWeek)
        ->and($scheduledDays)->toBe($trainingDays)
        ->and($schedule->rotations())->toHaveCount(3);

    foreach ($trainingDays as $day) {
        $session = $schedule->sessionFor($day);
        expect($schedule->includedWorkoutsFor($session->primary_muscle_group))->not->toBeEmpty();
    }
})->with([
    'beginner full body' => ['beginner-full-body', 3, ['Monday', 'Wednesday', 'Friday']],
    'upper/lower' => ['upper-lower', 4, ['Monday', 'Tuesday', 'Thursday', 'Friday']],
]);

test('a user on another programme gets its sessions and rotation on the dashboard and in the API', function () {
    $this->travelTo(PROGRAMME_TUESDAY);
    $user = User::factory()->create([
        'programme_id' => upperLower()->id,
        'programme_started_on' => '2026-12-14',
        'api_identifier' => 'programme-id',
        'api_token' => 'programme-token',
    ]);
    $this->actingAs($user);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Legs A &amp; Core A', false)
        ->assertSee('4 sets × 6 reps');

    $response = $this->getJson('/api/programme-id/programme-token/workouts')->assertOk();

    expect($response->json('rotation.program'))->toBe('Heavy')
        ->and($response->json('rotation.sets'))->toBe(4)
        ->and(collect($response->json('upcomingWorkouts'))->pluck('equipment')->all())
        ->toBe(['(Ben.) Squat', 'Leg press', 'Leg extensions', 'Weighted ab crunches', 'Plank']);
});

test('the schedule page offers the programmes and switching clears customisations', function () {
    $this->travelTo(PROGRAMME_TUESDAY);
    $user = User::factory()->create(['programme_started_on' => '2026-11-02']);
    UserDay::factory()->for($user)->create(['day' => 'Monday', 'session' => null]);
    $user->excludedWorkouts()->attach(Workout::where('equipment', 'Pec fly')->value('id'));
    $this->actingAs($user);

    Livewire::test('pages.schedule')
        ->assertSee('Beginner full body')
        ->assertSee('Upper/Lower')
        ->assertSee('4 days a week')
        ->call('confirmProgrammeSwitch', upperLower()->id)
        ->assertSet('showProgrammeConfirmation', true)
        ->assertSee('Your day and exercise changes are cleared')
        ->call('switchProgramme')
        ->assertDispatched('celebrate')
        ->assertSee("You're on", false);

    $user->refresh();

    expect($user->programme_id)->toBe(upperLower()->id)
        ->and($user->programme_started_on->toDateString())->toBe('2026-12-15')
        ->and($user->scheduleDays()->count())->toBe(0)
        ->and($user->excludedWorkouts()->count())->toBe(0)
        ->and((new UserSchedule($user))->rotationWeekFor(now()))->toBe(1);
});

test('switching back to the default programme stores no programme', function () {
    $user = User::factory()->create(['programme_id' => upperLower()->id]);
    $this->actingAs($user);

    Livewire::test('pages.schedule')
        ->call('confirmProgrammeSwitch', Programme::default()->id)
        ->call('switchProgramme');

    expect($user->fresh()->programme_id)->toBeNull();
});

test('a day can only be moved to a session of the user\'s own programme', function () {
    $user = User::factory()->create(['programme_id' => Programme::where('slug', 'beginner-full-body')->value('id')]);
    $this->actingAs($user);

    Livewire::test('pages.schedule')
        ->call('startEditing')
        ->set('dayPlan.Tuesday', 'd')
        ->assertHasErrors('dayPlan.Tuesday')
        ->set('dayPlan.Tuesday', 'b')
        ->assertHasNoErrors();

    expect($user->scheduleDays()->pluck('session', 'day')->all())->toBe(['Tuesday' => 'b']);
});

test('an exercise from another programme cannot be switched off or swapped', function (string $method, array $extraArguments) {
    $user = User::factory()->create(['programme_id' => upperLower()->id]);
    $classicOnly = Workout::where('programme_id', Programme::default()->id)->where('equipment', 'Close chest squeeze')->sole();
    $this->actingAs($user);

    Livewire::test('pages.schedule')
        ->call($method, $classicOnly->id, ...$extraArguments)
        ->assertNotFound();

    expect($user->excludedWorkouts()->count())->toBe(0);
})->with([
    'switch off' => ['toggleExercise', []],
    'swap' => ['swapExercise', [1]],
]);

test('admins can edit any programme', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $rotation = Rotation::where('programme_id', upperLower()->id)->where('week', 2)->sole();

    Livewire::test('admin.manage-schedule')
        ->assertSee('Contraction')
        ->set('programmeId', upperLower()->id)
        ->assertSee('Moderate')
        ->assertDontSee('Contraction')
        ->call('editRotation', $rotation->id)
        ->set('rotationProgram', 'Hypertrophy')
        ->call('saveRotation')
        ->assertHasNoErrors();

    expect($rotation->fresh()->program)->toBe('Hypertrophy')
        ->and(Rotation::where('programme_id', Programme::default()->id)->where('week', 2)->value('program'))->toBe('Volume');
});

test('admins edit rows only through the programme they selected', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $otherProgrammeRotation = Rotation::where('programme_id', upperLower()->id)->firstOrFail();

    Livewire::test('admin.manage-schedule')
        ->call('editRotation', $otherProgrammeRotation->id)
        ->assertNotFound();
});

test('admins can create a programme by copying one', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    Livewire::test('admin.manage-schedule')
        ->set('programmeId', upperLower()->id)
        ->set('copyName', 'Upper/Lower for runners')
        ->call('copyProgramme')
        ->assertHasNoErrors()
        ->assertSee("You're now editing it");

    $copy = Programme::where('name', 'Upper/Lower for runners')->sole();

    expect($copy->is_default)->toBeFalse()
        ->and($copy->slug)->toBe('upperlower-for-runners')
        ->and($copy->days()->count())->toBe(7)
        ->and($copy->workoutSessions()->count())->toBe(4)
        ->and($copy->workouts()->count())->toBe(upperLower()->workouts()->count())
        ->and($copy->rotations()->pluck('program')->sort()->values()->all())->toBe(['Heavy', 'Moderate', 'Volume']);
});

test('a copy needs a new, unused name', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    Livewire::test('admin.manage-schedule')
        ->set('copyName', 'Upper/Lower')
        ->call('copyProgramme')
        ->assertHasErrors('copyName');
});

test('non-admins cannot edit or copy programmes', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]));

    $this->get(route('admin.schedule'))->assertForbidden();
    Livewire::test('admin.manage-schedule')->assertForbidden();
});
