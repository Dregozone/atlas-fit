<?php

use App\Models\BodyWeight;
use App\Models\BodyWeightGoal;
use App\Models\CompletedWorkout;
use App\Models\Consumed;
use App\Models\Login;
use App\Models\MealItem;
use App\Models\TrainingMax;
use App\Models\User;
use App\Models\UserDay;
use App\Models\Workout;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * Give a user one row in every user-owned table.
 */
function giveUserDataInEveryTable(User $user, string $marker): void
{
    $mealItem = MealItem::create(['name' => "{$marker} oats", 'carbs' => 27, 'protein' => 5, 'fat' => 3, 'calories' => 150]);
    $workout = Workout::create(['session' => 'Push', 'exercise_no' => 1, 'equipment' => "{$marker} press"]);

    $squat = CompletedWorkout::create(['user_id' => $user->id, 'equipment' => "{$marker} squat", 'sets' => 5, 'reps' => 5, 'weight' => 185]);
    $squat->completedSets()->createMany([['set_no' => 1, 'reps' => 5, 'weight' => 185], ['set_no' => 2, 'reps' => 4, 'weight' => 185]]);
    CompletedWorkout::create(['user_id' => $user->id, 'equipment' => "{$marker} bench", 'sets' => 3, 'reps' => 8, 'weight' => 135, 'is_deleted' => true]);
    Consumed::create(['user_id' => $user->id, 'meal_item_id' => $mealItem->id, 'quantity' => 2]);
    BodyWeight::create(['user_id' => $user->id, 'weight_in_lbs' => 180.5]);
    BodyWeightGoal::create(['user_id' => $user->id, 'start_weight' => 190, 'milestone_goal_weight' => 180, 'milestone_date' => '2027-03-01', 'end_goal_weight' => 170]);
    UserDay::factory()->create(['user_id' => $user->id, 'day' => 'Monday', 'session' => null]);
    $user->excludedWorkouts()->attach($workout);
    TrainingMax::factory()->create(['user_id' => $user->id, 'equipment' => "{$marker} deadlift"]);
    Login::create(['user_id' => $user->id]);
    $user->createToken("{$marker} token");
    DB::table('sessions')->insert(['id' => "{$marker}-session", 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
}

/**
 * Read every file of an export ZIP into an array keyed by file name.
 *
 * @return array<string, string>
 */
function readExportZip(string $contents): array
{
    $path = tempnam(sys_get_temp_dir(), 'export-test-');
    file_put_contents($path, $contents);

    $zip = new ZipArchive;
    $zip->open($path);

    $files = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
    }

    $zip->close();
    unlink($path);

    return $files;
}

test('guests cannot download data', function () {
    $this->get(route('settings.export'))->assertRedirect(route('login'));
});

test('the export contains the user\'s own data and none of another user\'s', function () {
    $user = User::factory()->create(['name' => 'Alex Owner', 'email' => 'alex@example.com']);
    $otherUser = User::factory()->create(['email' => 'someone-else@example.com']);
    giveUserDataInEveryTable($user, 'Mine');
    giveUserDataInEveryTable($otherUser, 'Theirs');

    $response = $this->actingAs($user)->get(route('settings.export'));

    $response->assertOk()->assertDownload();
    $files = readExportZip($response->streamedContent());
    $data = json_decode($files['data.json'], true);
    expect(array_keys($files))->toContain('data.json', 'profile.csv', 'workouts.csv', 'workout_sets.csv', 'food_diary.csv', 'weigh_ins.csv', 'body_weight_goal.csv', 'schedule_days.csv', 'excluded_workouts.csv', 'training_maxes.csv', 'logins.csv', 'api_tokens.csv')
        ->and(implode("\n", $files))->not->toContain('Theirs')->not->toContain('someone-else@example.com');
    expect($data['profile'][0])->toMatchArray(['name' => 'Alex Owner', 'email' => 'alex@example.com'])->not->toHaveKey('password');
    expect($data['workouts'])->toHaveCount(2)
        ->and(collect($data['workouts'])->firstWhere('equipment', 'Mine bench')['is_deleted'])->toEqual(1);
    expect($data['workout_sets'])->toHaveCount(2)
        ->and($data['workout_sets'][1])->toMatchArray(['set_no' => 2, 'reps' => 4]);
    expect($data['food_diary'][0])->toMatchArray(['food' => 'Mine oats', 'quantity' => 2, 'protein_per_serving' => 5]);
    expect($data['weigh_ins'][0]['weight_in_lbs'])->toEqual(180.5);
    expect($data['body_weight_goal'])->toHaveCount(1);
    expect($data['schedule_days'][0])->toMatchArray(['day' => 'Monday', 'session' => null]);
    expect($data['excluded_workouts'][0]['equipment'])->toBe('Mine press');
    expect($data['training_maxes'][0]['equipment'])->toBe('Mine deadlift');
    expect($data['logins'])->toHaveCount(1);
    expect($data['api_tokens'][0])->toMatchArray(['name' => 'Mine token'])->not->toHaveKey('token');
    expect($files['workouts.csv'])->toStartWith('id,equipment,sets,reps,weight,notes,rpe,is_deleted,created_at,updated_at')
        ->toContain('"Mine squat",5,5,185,,,0');
});

test('downloads are rate limited', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->actingAs($user)->get(route('settings.export'))->assertOk();
    }

    $this->actingAs($user)->get(route('settings.export'))->assertTooManyRequests();
});

test('the profile page links to the data download', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('profile.edit'))->assertOk()->assertSee(route('settings.export'));
});

test('deleting an account removes every row the user owns and leaves other users alone', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    giveUserDataInEveryTable($user, 'Mine');
    giveUserDataInEveryTable($otherUser, 'Theirs');
    $this->actingAs($user);

    Livewire::test('settings.delete-user-form')
        ->set('password', 'password')
        ->call('deleteUser')
        ->assertHasNoErrors();

    $this->assertModelMissing($user);
    foreach (['completed_workouts', 'consumeds', 'body_weights', 'body_weight_goals', 'user_days', 'excluded_workouts', 'training_maxes', 'logins', 'sessions'] as $table) {
        $this->assertDatabaseMissing($table, ['user_id' => $user->id]);
        $this->assertDatabaseHas($table, ['user_id' => $otherUser->id]);
    }
    $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
    $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $otherUser->id]);
});
