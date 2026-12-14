<?php

use App\Models\CompletedWorkout;
use App\Models\User;
use App\Models\UserWorkoutSubstitution;
use App\Models\Workout;
use App\Services\UserSchedule;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function seededWorkout(string $equipment, string $session = 'Chest'): Workout
{
    return Workout::where('equipment', $equipment)->where('session', $session)->firstOrFail();
}

test('seeded exercises get display names without the benchmark prefix, cues and a benchmark flag', function () {
    $squat = seededWorkout('(Ben.) Squat', 'Legs');
    $pecFly = seededWorkout('Pec fly');

    expect($squat)
        ->display_name->toBe('Squat')
        ->is_benchmark->toBeTrue()
        ->description->not->toBeEmpty()
        ->and($pecFly)
        ->display_name->toBe('Pec fly')
        ->is_benchmark->toBeFalse()
        ->and(Workout::inProgramme()->whereNull('description')->count())->toBe(0);
});

test('the workouts page shows display names with a benchmark badge and keeps logging by equipment', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages.workouts')
        ->set('equipment', '(Ben.) Squat')
        ->set('weight', 100)
        ->call('logWorkout')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('completed_workouts', ['user_id' => $user->id, 'equipment' => '(Ben.) Squat']);
    $this->get(route('workouts'))
        ->assertOk()
        ->assertSeeText('Squat')
        ->assertSeeText('Benchmark')
        ->assertDontSeeText('(Ben.)');
});

test('the schedule shows display names and how-to cues', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('schedule'))
        ->assertOk()
        ->assertDontSeeText('(Ben.)')
        ->assertSee(seededWorkout('(Ben.) Bench press')->description)
        ->assertSee('Muscle group: Chest');
});

test('a substitute replaces the original on the dashboard for that user only', function () {
    // Mondays are seeded with session "a" (Chest + Shoulders).
    $this->travelTo(Carbon::parse('2026-07-06 09:00'));
    $user = User::factory()->create(['onboarded_at' => now()]);
    $otherUser = User::factory()->create(['onboarded_at' => now()]);
    $pecFly = seededWorkout('Pec fly');
    $floorPress = seededWorkout('Dumbbell floor press');
    $this->actingAs($user);

    Livewire::test('pages.schedule')
        ->call('toggleExercise', $pecFly->id)
        ->call('swapExercise', $pecFly->id, $floorPress->id)
        ->assertDispatched('celebrate', message: 'Swapped Pec fly for Dumbbell floor press.');

    $primary = collect(Livewire::test('pages.dashboard')->get('todaySchedule')['primary_exercises']);
    expect($primary->pluck('equipment')->first())->toBe('Dumbbell floor press')
        ->and($primary->pluck('equipment'))->not->toContain('Pec fly')
        ->and($primary)->toHaveCount(5);

    $this->actingAs($otherUser);
    $othersPrimary = collect(Livewire::test('pages.dashboard')->get('todaySchedule')['primary_exercises']);
    expect($othersPrimary->pluck('equipment')->first())->toBe('Pec fly')
        ->and($othersPrimary->pluck('equipment'))->not->toContain('Dumbbell floor press');
});

test('the API shows the substitute for that user only', function () {
    $this->travelTo(Carbon::parse('2026-07-06 09:00'));
    $user = User::factory()->create(['api_identifier' => 'swap-id', 'api_token' => 'swap-token']);
    User::factory()->create(['api_identifier' => 'other-id', 'api_token' => 'other-token']);
    $pecFly = seededWorkout('Pec fly');
    $user->excludedWorkouts()->attach($pecFly);
    UserWorkoutSubstitution::create(['user_id' => $user->id, 'workout_id' => $pecFly->id, 'substitute_workout_id' => seededWorkout('Incline press ups')->id]);

    $mine = collect($this->getJson('/api/swap-id/swap-token/workouts')->assertOk()->json('upcomingWorkouts'));
    $theirs = collect($this->getJson('/api/other-id/other-token/workouts')->assertOk()->json('upcomingWorkouts'));

    expect($mine->first())->toMatchArray(['equipment' => 'Incline press ups', 'substitutes_for_workout_id' => $pecFly->id])
        ->and($mine->pluck('equipment'))->not->toContain('Pec fly')
        ->and($theirs->first()['equipment'])->toBe('Pec fly');
});

test('removing a swap restores the original exercise', function () {
    $user = User::factory()->create();
    $pecFly = seededWorkout('Pec fly');
    $this->actingAs($user);

    Livewire::test('pages.schedule')
        ->call('swapExercise', $pecFly->id, seededWorkout('Dumbbell floor press')->id)
        ->call('removeSwap', $pecFly->id);

    $this->assertDatabaseMissing('user_workout_substitutions', ['user_id' => $user->id]);
    expect($user->excludedWorkouts()->count())->toBe(0)
        ->and((new UserSchedule($user->fresh()))->includedWorkoutsFor('Chest')->first()->equipment)->toBe('Pec fly');
});

test('switching a swapped exercise back on removes the swap', function () {
    $user = User::factory()->create();
    $pecFly = seededWorkout('Pec fly');
    $this->actingAs($user);

    Livewire::test('pages.schedule')
        ->call('swapExercise', $pecFly->id, seededWorkout('Dumbbell floor press')->id)
        ->call('toggleExercise', $pecFly->id);

    $this->assertDatabaseMissing('user_workout_substitutions', ['user_id' => $user->id]);
    expect($user->excludedWorkouts()->count())->toBe(0);
});

test('resetting the schedule removes swaps', function () {
    $user = User::factory()->create();
    $pecFly = seededWorkout('Pec fly');
    $this->actingAs($user);

    Livewire::test('pages.schedule')
        ->call('swapExercise', $pecFly->id, seededWorkout('Dumbbell floor press')->id)
        ->call('resetToProgramme');

    $this->assertDatabaseMissing('user_workout_substitutions', ['user_id' => $user->id]);
});

test('an exercise can only be swapped for an alternative from the same muscle group', function (string $substituteEquipment, string $substituteSession) {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages.schedule')
        ->call('swapExercise', seededWorkout('Pec fly')->id, seededWorkout($substituteEquipment, $substituteSession)->id)
        ->assertNotFound();

    $this->assertDatabaseMissing('user_workout_substitutions', ['user_id' => $user->id]);
})->with([
    'another muscle group' => ['Goblet squat', 'Legs'],
    'a programme exercise' => ['Chest press', 'Chest'],
]);

test('the edit view offers swaps for a switched off exercise', function () {
    $user = User::factory()->create();
    $user->excludedWorkouts()->attach(seededWorkout('Pec fly'));
    $this->actingAs($user);

    Livewire::test('pages.schedule')
        ->call('startEditing')
        ->assertSee('Instead of Pec fly')
        ->assertSee('Dumbbell floor press');
});

test('personal bests still match logged workouts on equipment', function () {
    $user = User::factory()->create();
    CompletedWorkout::create(['user_id' => $user->id, 'equipment' => '(Ben.) Squat', 'sets' => 5, 'reps' => 5, 'weight' => 225]);
    $this->actingAs($user);

    $achievement = Livewire::test('pages.dashboard')->get('achievements')->firstWhere('name', 'Squat 225lb (2 plates)');

    expect($achievement->unlocked)->toBeTrue();
});

test('admins can edit the exercise library fields', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $pecFly = seededWorkout('Pec fly');

    Livewire::test('admin.manage-schedule')
        ->call('editWorkout', $pecFly->id)
        ->set('workoutDisplayName', 'Machine chest fly')
        ->set('workoutDescription', 'Squeeze the handles together.')
        ->set('workoutVideoUrl', 'https://example.com/pec-fly')
        ->set('workoutIsAlternative', true)
        ->call('saveWorkout')
        ->assertHasNoErrors();

    expect($pecFly->fresh())
        ->display_name->toBe('Machine chest fly')
        ->description->toBe('Squeeze the handles together.')
        ->video_url->toBe('https://example.com/pec-fly')
        ->is_alternative->toBeTrue()
        ->equipment->toBe('Pec fly');
});

test('the video link must be a web address', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $pecFly = seededWorkout('Pec fly');

    Livewire::test('admin.manage-schedule')
        ->call('editWorkout', $pecFly->id)
        ->set('workoutVideoUrl', 'javascript:alert(1)')
        ->call('saveWorkout')
        ->assertHasErrors(['workoutVideoUrl']);

    expect($pecFly->fresh()->video_url)->toBeNull();
});

test('non-admins cannot edit the exercise library', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]));

    Livewire::test('admin.manage-schedule')->assertForbidden();
});
