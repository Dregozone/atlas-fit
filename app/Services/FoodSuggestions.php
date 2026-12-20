<?php

namespace App\Services;

use App\Models\MealItem;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Ranks foods by how well one serving fits what is left of a user's macro targets for the day, with a
 * traffic light per macro: green if the day's total stays under 80% of the target, amber if it passes
 * 80%, red if it goes over.
 */
class FoodSuggestions
{
    public const GREEN = 'green';

    public const AMBER = 'amber';

    public const RED = 'red';

    public const NONE = 'none';

    /** A food scores 2 per green macro and 1 per amber, so 8 is a green on all four. */
    public const BEST_SCORE = 8;

    public const MACROS = ['protein', 'carbs', 'fat', 'calories'];

    /**
     * The foods with their traffic lights and score, best fit first.
     *
     * @param  Collection<int, MealItem>  $foods
     * @param  array{carbs: float|null, protein: float|null, fat: float|null, calories: float|null}  $goals
     * @return Collection<int, object{food: MealItem, states: array<string, string>, score: int}>
     */
    public function rank(Collection $foods, object $totals, array $goals): Collection
    {
        return $foods
            ->map(function (MealItem $food) use ($totals, $goals): object {
                $states = [];

                foreach (self::MACROS as $macro) {
                    $states[$macro] = $this->stateFor((float) $food->$macro, (float) $totals->$macro, $goals[$macro] !== null ? (float) $goals[$macro] : null);
                }

                return (object) [
                    'food' => $food,
                    'states' => $states,
                    'score' => collect($states)->sum(fn (string $state): int => match ($state) {
                        self::GREEN => 2,
                        self::AMBER => 1,
                        default => 0,
                    }),
                ];
            })
            ->sortByDesc('score')
            ->values();
    }

    /**
     * The best-fitting foods the user can see right now, or an empty collection when they have no
     * macro targets.
     *
     * @return Collection<int, object{food: MealItem, states: array<string, string>, score: int}>
     */
    public function bestFor(User $user, int $limit = 3): Collection
    {
        $goals = app(MacroTargets::class)->for($user);

        if (! $goals) {
            return collect();
        }

        $totals = app(DailyIntake::class)->totalsFor($user, (new UserClock($user))->today());
        $foods = MealItem::query()->active()->visibleTo($user)->orderBy('name')->get();

        return $this->rank($foods, $totals, $goals)
            ->filter(fn (object $ranked): bool => $ranked->score > 0)
            ->take($limit)
            ->values();
    }

    /**
     * The traffic light for one macro of one serving, given what has been eaten and the day's target.
     */
    public function stateFor(float $itemValue, float $currentTotal, ?float $dailyGoal): string
    {
        if ($dailyGoal === null || $dailyGoal <= 0) {
            return self::NONE;
        }

        $percentage = ($currentTotal + $itemValue) / $dailyGoal;

        return match (true) {
            $percentage > 1.00 => self::RED,
            $percentage > 0.80 => self::AMBER,
            default => self::GREEN,
        };
    }
}
