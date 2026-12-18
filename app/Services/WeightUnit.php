<?php

namespace App\Services;

use App\Models\User;

/**
 * The unit a user sees and enters weights in. Weights are always stored in lbs; this converts
 * on the way in (to lbs, 2 decimal places) and on the way out (to the user's unit).
 */
class WeightUnit
{
    public const LBS = 'lbs';

    public const KG = 'kg';

    public const UNITS = [self::LBS, self::KG];

    public const LBS_PER_KG = 2.20462;

    public function __construct(public string $unit = self::LBS)
    {
        if (! in_array($unit, self::UNITS, true)) {
            $this->unit = self::LBS;
        }
    }

    /**
     * The unit the given user has chosen, lbs when they haven't chosen (or there is no user).
     */
    public static function for(?User $user): self
    {
        return new self($user?->weight_unit ?: self::LBS);
    }

    public function isKg(): bool
    {
        return $this->unit === self::KG;
    }

    /**
     * The unit's short label, e.g. "kg".
     */
    public function label(): string
    {
        return $this->unit;
    }

    /**
     * A stored lbs value in the user's unit, rounded for display.
     */
    public function fromLbs(float $lbs, int $precision = 1): float
    {
        return round($this->isKg() ? $lbs / self::LBS_PER_KG : $lbs, $precision);
    }

    /**
     * A value the user entered in their unit, converted to lbs for storing.
     */
    public function toLbs(float $value): float
    {
        return round($this->isKg() ? $value * self::LBS_PER_KG : $value, 2);
    }

    /**
     * A stored lbs value as a number in the user's unit, without trailing zeros (e.g. "100", "82.5").
     */
    public function number(float $lbs, int $precision = 1): string
    {
        $formatted = number_format($this->fromLbs($lbs, $precision), $precision, '.', ',');

        return $precision > 0 ? rtrim(rtrim($formatted, '0'), '.') : $formatted;
    }

    /**
     * A stored lbs value with its unit, e.g. "100 kg".
     */
    public function format(float $lbs, int $precision = 1): string
    {
        return $this->number($lbs, $precision).' '.$this->label();
    }

    /**
     * The amount the weight steppers change by.
     */
    public function step(): float
    {
        return 2.5;
    }

    /**
     * The plates offered as quick-add buttons (each added in pairs).
     *
     * @return array<int, float>
     */
    public function plates(): array
    {
        return $this->isKg() ? [1.25, 2.5, 5, 10, 20] : [5, 10, 25, 45];
    }
}
