<?php

namespace App\Services;

/**
 * One-rep max maths: estimating a max from a set, and the weight to lift for a percentage of it.
 */
class OneRepMax
{
    /**
     * Target weights are rounded down to a multiple of this (in lbs), to match the plates available.
     */
    public const ROUND_DOWN_TO_LBS = 5;

    /**
     * Estimated one-rep max using the Epley formula: weight × (1 + reps / 30). A single rep is its own max.
     */
    public static function estimate(float $weight, int $reps): float
    {
        if ($reps <= 1) {
            return round($weight, 2);
        }

        return round($weight * (1 + $reps / 30), 2);
    }

    /**
     * The weight to lift for a percentage of the one-rep max, rounded down to the nearest 5 lbs.
     */
    public static function targetWeight(float $oneRepMax, float $percent): float
    {
        $exact = $oneRepMax * $percent / 100;

        return floor(round($exact, 6) / self::ROUND_DOWN_TO_LBS) * self::ROUND_DOWN_TO_LBS;
    }

    /**
     * A weight in lbs for display, without trailing zeros (e.g. 185, 182.5).
     */
    public static function formatLbs(float $lbs): string
    {
        return rtrim(rtrim(number_format($lbs, 1, '.', ''), '0'), '.');
    }
}
