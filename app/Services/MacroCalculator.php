<?php

namespace App\Services;

/**
 * Daily macro targets. With a detailed profile (sex, height, age and activity level) targets come from
 * the Mifflin-St Jeor TDEE; without one, from the simple body-weight formula (1 g/lb protein and carbs).
 */
class MacroCalculator
{
    const BULKING = 1.1;

    const MAINTAINING = 1.0;

    const CUTTING = 0.9;

    /**
     * Multipliers from BMR to total daily energy expenditure, by activity level.
     *
     * @var array<string, float>
     */
    const ACTIVITY_FACTORS = [
        'sedentary' => 1.2,
        'light' => 1.375,
        'moderate' => 1.55,
        'very' => 1.725,
        'extra' => 1.9,
    ];

    const SEXES = ['male', 'female'];

    /**
     * Calorie change from TDEE for each goal when using the detailed profile.
     *
     * @var array<string, float>
     */
    const TDEE_ADJUSTMENTS = [
        'Bulking' => 0.10,
        'Maintaining' => 0.0,
        'Cutting' => -0.20,
    ];

    /** Protein per kg of body weight with a detailed profile: more when cutting, to keep muscle. */
    const PROTEIN_G_PER_KG_CUTTING = 2.0;

    const PROTEIN_G_PER_KG = 1.8;

    /** Share of calories from fat with a detailed profile. */
    const FAT_SHARE_OF_CALORIES = 0.25;

    /** Carbs are cut by this share on rest days, with calories following. */
    const REST_DAY_CARB_REDUCTION = 0.15;

    private float $weight = 0;

    private ?string $sex = null;

    private ?float $heightCm = null;

    private ?int $ageYears = null;

    private ?string $activityLevel = null;

    private bool $isRestDay = false;

    private ?float $bmr = null;

    private ?float $tdee = null;

    private string $goal = 'Maintaining';

    private float $carbs = 0;

    private float $protein = 0;

    private float $fat = 0;

    private float $calories = 0;

    public function setWeightLbs(float $weight): void
    {
        $this->weight = $weight;
    }

    public function setGoal(string $goal): void
    {
        if (! in_array($goal, ['Bulking', 'Maintaining', 'Cutting'])) {
            throw new \InvalidArgumentException("Goal '{$goal}' is not recognised.");
        }
        $this->goal = $goal;
    }

    /**
     * Use the Mifflin-St Jeor formula instead of the simple body-weight formula.
     */
    public function setProfile(string $sex, float $heightCm, int $ageYears, string $activityLevel): void
    {
        if (! in_array($sex, self::SEXES, true)) {
            throw new \InvalidArgumentException("Sex '{$sex}' is not recognised.");
        }

        if (! array_key_exists($activityLevel, self::ACTIVITY_FACTORS)) {
            throw new \InvalidArgumentException("Activity level '{$activityLevel}' is not recognised.");
        }

        $this->sex = $sex;
        $this->heightCm = $heightCm;
        $this->ageYears = $ageYears;
        $this->activityLevel = $activityLevel;
    }

    /**
     * Lower carbs (and so calories) for a rest day.
     */
    public function setRestDay(bool $isRestDay): void
    {
        $this->isRestDay = $isRestDay;
    }

    public function usesProfile(): bool
    {
        return $this->sex !== null;
    }

    public function findMacros(): void
    {
        $this->usesProfile() ? $this->findMacrosFromProfile() : $this->findMacrosFromBodyWeight();

        if ($this->isRestDay) {
            $this->carbs *= 1 - self::REST_DAY_CARB_REDUCTION;
        }

        $this->calories = $this->calculateCalories($this->carbs, $this->protein, $this->fat);
    }

    /**
     * Mifflin-St Jeor basal metabolic rate in kcal: 10 × kg + 6.25 × cm − 5 × age, +5 for men, −161 for women.
     */
    public function calculateBmr(float $weightKg, float $heightCm, int $ageYears, string $sex): float
    {
        return (10 * $weightKg) + (6.25 * $heightCm) - (5 * $ageYears) + ($sex === 'male' ? 5 : -161);
    }

    private function findMacrosFromProfile(): void
    {
        $weightKg = $this->weight / WeightUnit::LBS_PER_KG;

        $this->bmr = $this->calculateBmr($weightKg, $this->heightCm, $this->ageYears, $this->sex);
        $this->tdee = $this->bmr * self::ACTIVITY_FACTORS[$this->activityLevel];

        $targetCalories = $this->tdee * (1 + self::TDEE_ADJUSTMENTS[$this->goal]);

        $this->protein = $weightKg * ($this->goal === 'Cutting' ? self::PROTEIN_G_PER_KG_CUTTING : self::PROTEIN_G_PER_KG);
        $this->fat = ($targetCalories * self::FAT_SHARE_OF_CALORIES) / 9;
        $this->carbs = max(0, ($targetCalories - ($this->protein * 4) - ($this->fat * 9)) / 4);
    }

    private function findMacrosFromBodyWeight(): void
    {
        $this->protein = $this->carbs = $this->weight;

        $perc1Calories = ($this->protein * 4) / 40; // 1% of calories (40/40/20 p/c/f split)
        $this->fat = floor(($perc1Calories * 20) / 9); // 9 cal/g fat

        $modifier = match ($this->goal) {
            'Bulking' => self::BULKING,
            'Cutting' => self::CUTTING,
            default => self::MAINTAINING,
        };

        $this->protein *= $modifier;
        $this->carbs *= $modifier;
        $this->fat *= $modifier;
    }

    public function calculateCalories(float $carbs, float $protein, float $fat): float
    {
        return ($protein * 4) + ($carbs * 4) + ($fat * 9);
    }

    public function getGoal(): string
    {
        return $this->goal;
    }

    public function getCarbs(): float
    {
        return $this->carbs;
    }

    public function getProtein(): float
    {
        return $this->protein;
    }

    public function getFat(): float
    {
        return $this->fat;
    }

    public function getCalories(): float
    {
        return $this->calories;
    }

    /**
     * The calorie change the goal makes, as a fraction (e.g. -0.2 for a 20% deficit).
     */
    public function goalAdjustment(): float
    {
        if ($this->usesProfile()) {
            return self::TDEE_ADJUSTMENTS[$this->goal];
        }

        return match ($this->goal) {
            'Bulking' => self::BULKING,
            'Cutting' => self::CUTTING,
            default => self::MAINTAINING,
        } - 1;
    }

    /**
     * Basal metabolic rate, or null when using the simple formula.
     */
    public function getBmr(): ?float
    {
        return $this->bmr;
    }

    /**
     * Total daily energy expenditure, or null when using the simple formula.
     */
    public function getTdee(): ?float
    {
        return $this->tdee;
    }
}
