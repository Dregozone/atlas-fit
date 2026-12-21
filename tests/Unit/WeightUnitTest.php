<?php

use App\Services\WeightUnit;

test('kg values are stored as lbs to 2 decimal places and read back unchanged', function (float $kg, float $lbs) {
    $unit = new WeightUnit(WeightUnit::KG);

    expect($unit->toLbs($kg))->toBe($lbs)
        ->and($unit->fromLbs($unit->toLbs($kg)))->toBe($kg);
})->with([
    [100, 220.46],
    [84.2, 185.63],
    [62.5, 137.79],
]);

test('lbs values pass through unchanged', function () {
    $unit = new WeightUnit(WeightUnit::LBS);

    expect($unit->toLbs(185.5))->toBe(185.5)
        ->and($unit->format(185.5))->toBe('185.5 lbs')
        ->and($unit->format(225))->toBe('225 lbs');
});

test('kg formatting drops trailing zeros', function () {
    expect((new WeightUnit(WeightUnit::KG))->format(220.46))->toBe('100 kg');
});

test('an unknown unit falls back to lbs', function () {
    expect((new WeightUnit('stone'))->unit)->toBe(WeightUnit::LBS);
});

test('plate buttons match the unit', function () {
    expect((new WeightUnit(WeightUnit::KG))->plates())->toBe([1.25, 2.5, 5, 10, 20])
        ->and((new WeightUnit(WeightUnit::LBS))->plates())->toBe([5, 10, 25, 45]);
});

test('whole-number formatting keeps the zeros of round numbers', function () {
    expect((new WeightUnit(WeightUnit::LBS))->format(200, 0))->toBe('200 lbs')
        ->and((new WeightUnit(WeightUnit::LBS))->format(1050, 0))->toBe('1,050 lbs');
});
