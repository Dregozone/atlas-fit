<?php

use App\Services\OneRepMax;

test('the Epley formula estimates a one-rep max from a set', function (float $weight, int $reps, float $expected) {
    expect(OneRepMax::estimate($weight, $reps))->toBe($expected);
})->with([
    '5 reps' => [205, 5, 239.17],
    '10 reps' => [150, 10, 200.0],
    '3 reps' => [300, 3, 330.0],
]);

test('a single rep is its own one-rep max', function () {
    expect(OneRepMax::estimate(315, 1))->toBe(315.0);
});

test('target weights are rounded down to the nearest 5 lbs', function (float $oneRepMax, float $percent, float $expected) {
    expect(OneRepMax::targetWeight($oneRepMax, $percent))->toBe($expected);
})->with([
    'rounds down' => [231, 80, 180.0],
    'exact multiple stays' => [250, 80, 200.0],
    'just under a multiple' => [249, 80, 195.0],
    'half' => [233, 50, 115.0],
]);

test('weights are displayed without trailing zeros', function () {
    expect(OneRepMax::formatLbs(185.0))->toBe('185')
        ->and(OneRepMax::formatLbs(182.5))->toBe('182.5');
});
