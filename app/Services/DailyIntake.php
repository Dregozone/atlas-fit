<?php

namespace App\Services;

use App\Models\Consumed;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What a user has eaten on one of their local calendar days.
 */
class DailyIntake
{
    /**
     * The day's total carbs, protein, fat and calories (zero when nothing is logged).
     */
    public function totalsFor(User $user, CarbonInterface $localDate): Consumed
    {
        return $this->entriesQuery($user, $localDate)
            ->join('meal_items', 'consumeds.meal_item_id', '=', 'meal_items.id')
            ->selectRaw('
                COALESCE(SUM(consumeds.quantity * meal_items.carbs), 0) AS carbs,
                COALESCE(SUM(consumeds.quantity * meal_items.protein), 0) AS protein,
                COALESCE(SUM(consumeds.quantity * meal_items.fat), 0) AS fat,
                COALESCE(SUM(consumeds.quantity * meal_items.calories), 0) AS calories
            ')
            ->first();
    }

    /**
     * The day's diary: one row per food item with its servings and macros.
     *
     * @return Collection<int, Consumed>
     */
    public function itemsFor(User $user, CarbonInterface $localDate): Collection
    {
        return $this->entriesQuery($user, $localDate)
            ->join('meal_items', 'consumeds.meal_item_id', '=', 'meal_items.id')
            ->selectRaw('
                meal_items.id AS meal_item_id,
                meal_items.name,
                SUM(consumeds.quantity) AS quantity,
                SUM(consumeds.quantity * meal_items.carbs) AS carbs,
                SUM(consumeds.quantity * meal_items.protein) AS protein,
                SUM(consumeds.quantity * meal_items.fat) AS fat,
                SUM(consumeds.quantity * meal_items.calories) AS calories
            ')
            ->groupBy('meal_items.id', 'meal_items.name')
            ->get();
    }

    /**
     * Remove every entry of the given food item from the day's diary.
     */
    public function removeItem(User $user, CarbonInterface $localDate, int $mealItemId): void
    {
        $this->entriesQuery($user, $localDate)
            ->where('consumeds.meal_item_id', $mealItemId)
            ->delete();
    }

    /**
     * @return Builder<Consumed>
     */
    private function entriesQuery(User $user, CarbonInterface $localDate): Builder
    {
        [$start, $end] = (new UserClock($user))->utcBoundsFor($localDate);

        return Consumed::query()
            ->where('consumeds.user_id', $user->id)
            ->where('consumeds.created_at', '>=', $start)
            ->where('consumeds.created_at', '<', $end);
    }
}
