<?php

namespace App\Services;

use App\Models\User;

/**
 * A user's daily macro targets, from their fitness goal and their current body weight, and from
 * their detailed profile (sex, height, age and activity level) when it is complete. On rest days
 * carbs are lowered unless the user has turned rest-day targets off.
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

    /** Targets from the Mifflin-St Jeor TDEE (detailed profile complete). */
    public const METHOD_TDEE = 'tdee';

    /** Targets from the simple body-weight formula (detailed profile missing or incomplete). */
    public const METHOD_SIMPLE = 'simple';

    /**
     * Daily targets, or null when the user has no fitness goal or no weight to work from.
     *
     * @return array{carbs: float, protein: float, fat: float, calories: float, weight_lbs: float, weight_source: string, method: string, tdee: float|null, goal_adjustment_percent: int, is_rest_day: bool}|null
     */
    public function for(User $user): ?array
    {
        $weight = $this->weightFor($user);

        if (! $weight || ! $user->fitness_goal) {
            return null;
        }

        $isRestDay = $this->isRestDayTargets($user);
        $calculator = $this->calculatorFor($user, $weight['lbs'], $user->fitness_goal, $isRestDay);

        return [
            'carbs' => round($calculator->getCarbs()),
            'protein' => round($calculator->getProtein()),
            'fat' => round($calculator->getFat()),
            'calories' => round($calculator->getCalories()),
            'weight_lbs' => $weight['lbs'],
            'weight_source' => $weight['source'],
            'method' => $calculator->usesProfile() ? self::METHOD_TDEE : self::METHOD_SIMPLE,
            'tdee' => $calculator->getTdee() !== null ? round($calculator->getTdee()) : null,
            'goal_adjustment_percent' => (int) round($calculator->goalAdjustment() * 100),
            'is_rest_day' => $isRestDay,
        ];
    }

    /**
     * The calories the user would eat to hold their current weight on a training day, or null when
     * there is no weight to work from.
     */
    public function maintenanceCaloriesFor(User $user): ?float
    {
        $weight = $this->weightFor($user);

        if (! $weight) {
            return null;
        }

        return round($this->calculatorFor($user, $weight['lbs'], 'Maintaining', false)->getCalories());
    }

    /**
     * Whether the user has filled in every field the TDEE formula needs.
     */
    public function hasDetailedProfile(User $user): bool
    {
        return in_array($user->sex, MacroCalculator::SEXES, true)
            && $user->height_cm
            && $user->birth_date
            && array_key_exists((string) $user->activity_level, MacroCalculator::ACTIVITY_FACTORS);
    }

    /**
     * Whether today's targets are rest-day targets: the user has them switched on and today is a rest
     * day in their schedule.
     */
    public function isRestDayTargets(User $user): bool
    {
        if (! ($user->rest_day_targets ?? true)) {
            return false;
        }

        $today = (new UserClock($user))->today();

        return (new UserSchedule($user))->sessionKeyFor($today->format('l')) === null;
    }

    private function calculatorFor(User $user, float $weightLbs, string $goal, bool $isRestDay): MacroCalculator
    {
        $calculator = new MacroCalculator;
        $calculator->setWeightLbs($weightLbs);
        $calculator->setGoal($goal);
        $calculator->setRestDay($isRestDay);

        if ($this->hasDetailedProfile($user)) {
            $calculator->setProfile(
                $user->sex,
                (float) $user->height_cm,
                (int) $user->birth_date->diffInYears((new UserClock($user))->today()),
                $user->activity_level,
            );
        }

        $calculator->findMacros();

        return $calculator;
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
