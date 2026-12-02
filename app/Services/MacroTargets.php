<?php

namespace App\Services;

use App\Models\User;

/**
 * A user's daily macro targets, from their fitness goal and their current body weight.
 */
class MacroTargets
{
    /**
     * Weigh-ins within this many days are averaged to give the current weight.
     */
    public const AVERAGE_WINDOW_DAYS = 7;

    public const SOURCE_AVERAGE = 'average';

    public const SOURCE_LATEST = 'latest';

    public const SOURCE_PROFILE = 'profile';

    /**
     * Daily targets, or null when the user has no fitness goal or no weight to work from.
     *
     * @return array{carbs: float, protein: float, fat: float, calories: float, weight_lbs: float, weight_source: string}|null
     */
    public function for(User $user): ?array
    {
        $weight = $this->weightFor($user);

        if (! $weight || ! $user->fitness_goal) {
            return null;
        }

        $calculator = new MacroCalculator;
        $calculator->setWeightLbs($weight['lbs']);
        $calculator->setGoal($user->fitness_goal);
        $calculator->findMacros();

        return [
            'carbs' => round($calculator->getCarbs()),
            'protein' => round($calculator->getProtein()),
            'fat' => round($calculator->getFat()),
            'calories' => round($calculator->getCalories()),
            'weight_lbs' => $weight['lbs'],
            'weight_source' => $weight['source'],
        ];
    }

    /**
     * The weight macros are based on: the average of the last 7 days' weigh-ins, otherwise the latest
     * weigh-in, otherwise the profile weight. Null when there is none of these.
     *
     * @return array{lbs: float, source: string}|null
     */
    public function weightFor(User $user): ?array
    {
        $recentAverage = $user->bodyWeights()
            ->where('created_at', '>=', now()->subDays(self::AVERAGE_WINDOW_DAYS))
            ->avg('weight_in_lbs');

        if ($recentAverage !== null) {
            return ['lbs' => round((float) $recentAverage, 1), 'source' => self::SOURCE_AVERAGE];
        }

        $latest = $user->bodyWeights()->latest()->latest('id')->value('weight_in_lbs');

        if ($latest !== null) {
            return ['lbs' => round((float) $latest, 1), 'source' => self::SOURCE_LATEST];
        }

        if ($user->body_weight_lbs) {
            return ['lbs' => round((float) $user->body_weight_lbs, 1), 'source' => self::SOURCE_PROFILE];
        }

        return null;
    }
}
