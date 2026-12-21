<?php

use App\Models\Consumed;
use App\Models\MealItem;
use App\Models\SavedMeal;
use App\Models\User;
use App\Services\DailyIntake;
use App\Services\FoodSuggestions;
use App\Services\UserClock;
use Livewire\Livewire;

const NUTRITION_NOW = '2026-12-16 15:00:00';

test('a food a user adds is their own and shows a Mine badge', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages.nutrition')
        ->set('newItemName', 'My protein pancakes')
        ->set('newItemProtein', 20)
        ->call('addMealItem')
        ->assertHasNoErrors()
        ->assertSeeHtml('data-test="mine-badge"');

    expect(MealItem::where('name', 'My protein pancakes')->value('user_id'))->toBe($user->id);
});

test('a user\'s own food is invisible to other users', function () {
    $owner = User::factory()->create();
    $food = MealItem::factory()->for($owner, 'owner')->create(['name' => 'Secret family stew']);
    MealItem::factory()->create(['name' => 'Shared porridge']);

    Livewire::actingAs(User::factory()->create())
        ->test('pages.nutrition')
        ->assertSee('Shared porridge')
        ->assertDontSee('Secret family stew')
        ->call('quickAdd', $food->id)
        ->assertForbidden();

    expect(Consumed::where('meal_item_id', $food->id)->exists())->toBeFalse();
});

test('only the owner can edit or delete a food', function (string $method) {
    $food = MealItem::factory()->for(User::factory(), 'owner')->create();

    Livewire::actingAs(User::factory()->create())
        ->test('pages.nutrition')
        ->call($method, $food->id)
        ->assertForbidden();
})->with(['editMealItem', 'deleteMealItem']);

test('shared foods cannot be edited or deleted', function (string $method) {
    $food = MealItem::factory()->create();

    Livewire::actingAs(User::factory()->create(['is_admin' => true]))
        ->test('pages.nutrition')
        ->call($method, $food->id)
        ->assertForbidden();
})->with(['editMealItem', 'deleteMealItem']);

test('the owner can edit their food', function () {
    $owner = User::factory()->create();
    $food = MealItem::factory()->for($owner, 'owner')->create(['name' => 'Oats typo']);

    Livewire::actingAs($owner)
        ->test('pages.nutrition')
        ->call('editMealItem', $food->id)
        ->assertSet('newItemName', 'Oats typo')
        ->set('newItemName', 'Oats')
        ->set('newItemCarbs', 60)
        ->set('newItemProtein', 10)
        ->set('newItemFat', 5)
        ->call('addMealItem')
        ->assertHasNoErrors();

    expect($food->fresh())->name->toBe('Oats')->calories->toEqual(325.0);
});

test('deleting an eaten food hides it but keeps the diary history', function () {
    $owner = User::factory()->create();
    $food = MealItem::factory()->for($owner, 'owner')->create();
    Consumed::factory()->for($owner)->for($food)->create();

    Livewire::actingAs($owner)->test('pages.nutrition')->call('deleteMealItem', $food->id);

    expect($food->fresh()->is_active)->toBeFalse();
});

test('deleting a food that was never eaten removes it', function () {
    $owner = User::factory()->create();
    $food = MealItem::factory()->for($owner, 'owner')->create();

    Livewire::actingAs($owner)->test('pages.nutrition')->call('deleteMealItem', $food->id);

    expect(MealItem::find($food->id))->toBeNull();
});

test('an admin can share a personal food with everyone', function () {
    $food = MealItem::factory()->for(User::factory(), 'owner')->create(['name' => 'Great new snack']);

    Livewire::actingAs(User::factory()->create(['is_admin' => true]))
        ->test('pages.nutrition')
        ->assertSee('Great new snack')
        ->call('promoteMealItem', $food->id)
        ->assertHasNoErrors();

    expect($food->fresh()->user_id)->toBeNull();
});

test('a non-admin cannot share a personal food', function () {
    $owner = User::factory()->create();
    $food = MealItem::factory()->for($owner, 'owner')->create();

    Livewire::actingAs($owner)
        ->test('pages.nutrition')
        ->assertDontSeeHtml('data-test="personal-foods-review"')
        ->call('promoteMealItem', $food->id)
        ->assertForbidden();

    expect($food->fresh()->user_id)->toBe($owner->id);
});

test('recent foods are the user\'s own, most recent first, one per food', function () {
    $this->travelTo(NUTRITION_NOW);
    $user = User::factory()->create();
    [$oats, $eggs, $toast] = MealItem::factory()->count(3)->sequence(['name' => 'Oats'], ['name' => 'Eggs'], ['name' => 'Toast'])->create();
    Consumed::factory()->for($user)->for($oats)->create(['created_at' => now()->subDays(3)]);
    Consumed::factory()->for($user)->for($eggs)->create(['created_at' => now()->subDays(2)]);
    Consumed::factory()->for($user)->for($oats)->create(['created_at' => now()->subDay()]);
    Consumed::factory()->for(User::factory())->for($toast)->create();

    expect(app(DailyIntake::class)->recentFoodsFor($user)->pluck('name')->all())->toBe(['Oats', 'Eggs']);
});

test('favourites are per user', function () {
    [$user, $otherUser] = User::factory()->count(2)->create();
    $food = MealItem::factory()->create(['name' => 'Favourite yoghurt']);

    Livewire::actingAs($user)
        ->test('pages.nutrition')
        ->call('toggleFavourite', $food->id)
        ->assertSeeHtml('data-test="shortcut-favourites"');

    Livewire::actingAs($otherUser)
        ->test('pages.nutrition')
        ->assertDontSeeHtml('data-test="shortcut-favourites"');

    expect($user->favouriteMealItems()->pluck('meal_items.id')->all())->toBe([$food->id])
        ->and($otherUser->favouriteMealItems()->count())->toBe(0);
});

test('decimal servings add up correctly in the day\'s totals', function () {
    $user = User::factory()->create();
    $food = MealItem::factory()->create(['carbs' => 20, 'protein' => 10, 'fat' => 4, 'calories' => 156]);

    Livewire::actingAs($user)
        ->test('pages.nutrition')
        ->set("quickAddQuantities.{$food->id}", 1.5)
        ->call('quickAdd', $food->id)
        ->set("quickAddQuantities.{$food->id}", 0.25)
        ->call('quickAdd', $food->id)
        ->assertSee('0.25 servings of');

    $totals = app(DailyIntake::class)->totalsFor($user, (new UserClock($user))->today());

    expect((float) $totals->protein)->toBe(17.5)
        ->and((float) $totals->calories)->toBe(273.0);
});

test('a saved meal logs all its items in one tap', function () {
    $user = User::factory()->create();
    [$oats, $milk] = MealItem::factory()->count(2)->create();

    Livewire::actingAs($user)
        ->test('pages.nutrition')
        ->set("quickAddQuantities.{$oats->id}", 2)
        ->call('quickAdd', $oats->id)
        ->set("quickAddQuantities.{$milk->id}", 0.5)
        ->call('quickAdd', $milk->id)
        ->set('savedMealName', 'Usual breakfast')
        ->call('saveMeal')
        ->assertHasNoErrors();

    $meal = SavedMeal::where('user_id', $user->id)->sole();
    Consumed::query()->delete();

    Livewire::actingAs($user)->test('pages.nutrition')->call('logSavedMeal', $meal->id);

    expect(Consumed::where('user_id', $user->id)->orderBy('meal_item_id')->pluck('quantity', 'meal_item_id')->all())
        ->toBe([$oats->id => 2.0, $milk->id => 0.5]);
});

test('a saved meal cannot be made from an empty diary', function () {
    Livewire::actingAs(User::factory()->create())
        ->test('pages.nutrition')
        ->set('savedMealName', 'Nothing')
        ->call('saveMeal')
        ->assertHasErrors('savedMealName');

    expect(SavedMeal::count())->toBe(0);
});

test('another user\'s saved meal cannot be logged', function () {
    $meal = SavedMeal::factory()->create();

    Livewire::actingAs(User::factory()->create())
        ->test('pages.nutrition')
        ->call('logSavedMeal', $meal->id)
        ->assertNotFound();
});

test('food logged for yesterday counts on yesterday', function () {
    $this->travelTo(NUTRITION_NOW);
    $user = User::factory()->create();
    $food = MealItem::factory()->create(['calories' => 300]);
    $clock = new UserClock($user);

    Livewire::actingAs($user)
        ->withQueryParams(['day' => '2026-12-15'])
        ->test('pages.nutrition')
        ->assertSee('Yesterday')
        ->call('quickAdd', $food->id);

    $intake = app(DailyIntake::class);

    expect((float) $intake->totalsFor($user, $clock->today()->subDay())->calories)->toBe(300.0)
        ->and((float) $intake->totalsFor($user, $clock->today())->calories)->toBe(0.0);
});

test('the diary cannot go more than 7 days back or into the future', function (string $day) {
    $this->travelTo(NUTRITION_NOW);

    $component = Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['day' => $day])
        ->test('pages.nutrition');

    expect($component->get('selectedDay')->toDateString())->toBe('2026-12-16');
})->with(['8 days back' => '2026-12-08', 'tomorrow' => '2026-12-17', 'not a date' => 'yesterday']);

test('moving back a day goes no further than 7 days', function () {
    $this->travelTo(NUTRITION_NOW);
    $component = Livewire::actingAs(User::factory()->create())->test('pages.nutrition');

    foreach (range(1, 9) as $step) {
        $component->call('moveDay', -1);
    }

    expect($component->get('day'))->toBe('2026-12-09');
});

test('suggestions are the best-scoring foods, on the nutrition page and the dashboard', function () {
    MealItem::query()->delete();
    $user = User::factory()->create(['fitness_goal' => 'Maintaining', 'body_weight_lbs' => 180]);
    MealItem::factory()->create(['name' => 'Light salad', 'carbs' => 10, 'protein' => 5, 'fat' => 2, 'calories' => 78]);
    MealItem::factory()->create(['name' => 'Giant pizza', 'carbs' => 400, 'protein' => 200, 'fat' => 200, 'calories' => 4200]);

    $best = app(FoodSuggestions::class)->bestFor($user);

    expect($best->first()->food->name)->toBe('Light salad')
        ->and($best->first()->score)->toBe(FoodSuggestions::BEST_SCORE)
        ->and($best->pluck('food.name'))->not->toContain('Giant pizza');

    $this->actingAs($user);
    $this->get(route('nutrition'))->assertOk()->assertSeeHtml('data-test="best-fits"');

    Livewire::test('pages.dashboard')
        ->assertSee('Best fits right now')
        ->call('logSuggestion', MealItem::where('name', 'Light salad')->value('id'));

    expect(Consumed::where('user_id', $user->id)->count())->toBe(1);
});

test('suggestions are hidden without macro targets', function () {
    MealItem::factory()->create();
    $this->actingAs(User::factory()->create(['fitness_goal' => null, 'body_weight_lbs' => null]));

    $this->get(route('nutrition'))->assertOk()->assertDontSeeHtml('data-test="best-fits"');
    $this->get(route('dashboard'))->assertOk()->assertDontSee('Best fits right now');
});
