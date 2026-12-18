<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Warnings (never blocks) when a user's calorie target or weight-loss goal looks unsafe: calories
 * below a common minimum, or a milestone that means losing more than 1% of body weight a week.
 */
class HealthGuardrails
{
    public const MIN_CALORIES_FEMALE = 1200;

    /** The minimum for men, and for anyone who hasn't told us their sex. */
    public const MIN_CALORIES_DEFAULT = 1500;

    /** Losing more than this share of body weight a week is too fast. */
    public const MAX_WEEKLY_LOSS_SHARE = 0.01;

    /** Roughly the kcal in a pound of body fat, used to turn a weekly loss into a daily deficit. */
    public const KCAL_PER_LB = 3500;

    public const LOW_CALORIE_TARGET = 'low_calorie_target';

    public const LOW_GOAL_CALORIES = 'low_goal_calories';

    public const FAST_WEIGHT_LOSS = 'fast_weight_loss';

    public function __construct(private MacroTargets $macroTargets) {}

    public function minimumCaloriesFor(User $user): int
    {
        return $user->sex === 'female' ? self::MIN_CALORIES_FEMALE : self::MIN_CALORIES_DEFAULT;
    }

    /**
     * The warnings that apply to the user, keyed by kind, each a sentence to show them.
     *
     * @return array<string, string>
     */
    public function warningsFor(User $user): array
    {
        $warnings = [];
        $minimumCalories = $this->minimumCaloriesFor($user);
        $targets = $this->macroTargets->for($user);

        if ($targets && $targets['calories'] < $minimumCalories) {
            $warnings[self::LOW_CALORIE_TARGET] = sprintf(
                'Your daily target of %s kcal is below %s kcal, the usual minimum without medical supervision. Consider a smaller deficit.',
                number_format($targets['calories']),
                number_format($minimumCalories),
            );
        }

        $pace = $this->goalPaceFor($user);

        if ($pace && $pace['implied_calories'] !== null && $pace['implied_calories'] < $minimumCalories) {
            $warnings[self::LOW_GOAL_CALORIES] = sprintf(
                'Reaching your milestone on time means eating about %s kcal a day, below the usual minimum of %s kcal. Consider a later milestone date.',
                number_format($pace['implied_calories']),
                number_format($minimumCalories),
            );
        }

        if ($pace && $pace['weekly_loss_share'] > self::MAX_WEEKLY_LOSS_SHARE) {
            $warnings[self::FAST_WEIGHT_LOSS] = sprintf(
                'Your milestone means losing about %s%% of your body weight a week. More than 1%% a week is hard to sustain and risks losing muscle. Consider a later milestone date.',
                rtrim(rtrim(number_format($pace['weekly_loss_share'] * 100, 1), '0'), '.'),
            );
        }

        return $warnings;
    }

    /**
     * How fast the user's milestone means losing weight, or null when there is no future milestone
     * below their current weight.
     *
     * @return array{weekly_loss_share: float, implied_calories: float|null}|null
     */
    public function goalPaceFor(User $user): ?array
    {
        $goal = $user->bodyWeightGoal;
        $weight = $this->macroTargets->weightFor($user);

        if (! $goal || ! $weight) {
            return null;
        }

        $today = CarbonImmutable::parse((new UserClock($user))->today()->toDateString());
        $days = $today->diffInDays(CarbonImmutable::parse($goal->milestone_date->toDateString()), false);
        $lbsToLose = $weight['lbs'] - (float) $goal->milestone_goal_weight;

        if ($days <= 0 || $lbsToLose <= 0) {
            return null;
        }

        $maintenanceCalories = $this->macroTargets->maintenanceCaloriesFor($user);

        return [
            'weekly_loss_share' => ($lbsToLose / ($days / 7)) / $weight['lbs'],
            'implied_calories' => $maintenanceCalories !== null
                ? round($maintenanceCalories - ($lbsToLose * self::KCAL_PER_LB / $days))
                : null,
        ];
    }
}
