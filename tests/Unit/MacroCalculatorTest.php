<?php

use App\Services\MacroCalculator;
use App\Services\WeightUnit;

const EIGHTY_KG_IN_LBS = 80 * WeightUnit::LBS_PER_KG;

function profileCalculator(string $sex, string $activityLevel, string $goal, bool $isRestDay = false): MacroCalculator
{
    $calculator = new MacroCalculator;
    $calculator->setWeightLbs(EIGHTY_KG_IN_LBS);
    $calculator->setGoal($goal);
    $calculator->setProfile($sex, 180, 30, $activityLevel);
    $calculator->setRestDay($isRestDay);
    $calculator->findMacros();

    return $calculator;
}

test('the Mifflin-St Jeor targets follow sex, activity level and goal', function (string $sex, float $expectedBmr, string $activityLevel, float $activityFactor, string $goal, float $calorieMultiplier, float $proteinPerKg) {
    $calculator = profileCalculator($sex, $activityLevel, $goal);

    $expectedCalories = $expectedBmr * $activityFactor * $calorieMultiplier;

    expect($calculator->usesProfile())->toBeTrue()
        ->and($calculator->getBmr())->toEqualWithDelta($expectedBmr, 0.001)
        ->and($calculator->getTdee())->toEqualWithDelta($expectedBmr * $activityFactor, 0.001)
        ->and($calculator->getCalories())->toEqualWithDelta($expectedCalories, 0.001)
        ->and($calculator->getProtein())->toEqualWithDelta(80 * $proteinPerKg, 0.001)
        ->and($calculator->getFat() * 9)->toEqualWithDelta($expectedCalories * 0.25, 0.001)
        ->and($calculator->getCarbs())->toEqualWithDelta(($expectedCalories * 0.75 - 80 * $proteinPerKg * 4) / 4, 0.001);
})->with([
    // 10 × 80 kg + 6.25 × 180 cm − 5 × 30 years = 1,775, then +5 for men and −161 for women.
    'male' => ['male', 1780.0],
    'female' => ['female', 1614.0],
])->with([
    'sedentary' => ['sedentary', 1.2],
    'light' => ['light', 1.375],
    'moderate' => ['moderate', 1.55],
    'very active' => ['very', 1.725],
    'extra active' => ['extra', 1.9],
])->with([
    'cutting is 20% under TDEE with 2.0 g/kg protein' => ['Cutting', 0.8, 2.0],
    'maintaining is TDEE with 1.8 g/kg protein' => ['Maintaining', 1.0, 1.8],
    'bulking is 10% over TDEE with 1.8 g/kg protein' => ['Bulking', 1.1, 1.8],
]);

test('without a profile the simple body-weight formula is unchanged', function (string $goal, float $protein, float $fat, float $calories) {
    $calculator = new MacroCalculator;
    $calculator->setWeightLbs(200);
    $calculator->setGoal($goal);
    $calculator->findMacros();

    expect($calculator->usesProfile())->toBeFalse()
        ->and($calculator->getTdee())->toBeNull()
        ->and($calculator->getProtein())->toEqualWithDelta($protein, 0.001)
        ->and($calculator->getCarbs())->toEqualWithDelta($protein, 0.001)
        ->and($calculator->getFat())->toEqualWithDelta($fat, 0.001)
        ->and($calculator->getCalories())->toEqualWithDelta($calories, 0.001);
})->with([
    'maintaining' => ['Maintaining', 200, 44, 1996],
    'cutting' => ['Cutting', 180, 39.6, 1796.4],
    'bulking' => ['Bulking', 220, 48.4, 2195.6],
]);

test('rest days cut carbs by 15% and calories follow', function () {
    $trainingDay = profileCalculator('male', 'moderate', 'Maintaining');
    $restDay = profileCalculator('male', 'moderate', 'Maintaining', isRestDay: true);

    expect($restDay->getCarbs())->toEqualWithDelta($trainingDay->getCarbs() * 0.85, 0.001)
        ->and($restDay->getProtein())->toEqualWithDelta($trainingDay->getProtein(), 0.001)
        ->and($restDay->getFat())->toEqualWithDelta($trainingDay->getFat(), 0.001)
        ->and($restDay->getCalories())->toEqualWithDelta($trainingDay->getCalories() - $trainingDay->getCarbs() * 0.15 * 4, 0.001);
});

test('an unknown sex or activity level is rejected', function (string $sex, string $activityLevel) {
    (new MacroCalculator)->setProfile($sex, 180, 30, $activityLevel);
})->with([
    'sex' => ['other', 'moderate'],
    'activity level' => ['male', 'couch'],
])->throws(InvalidArgumentException::class);
