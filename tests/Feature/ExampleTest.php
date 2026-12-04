<?php

test('returns a successful response', function () {
    $response = $this->get(route('home'));

    $response->assertOk();
});

test('the landing page describes features the app has today', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Free to use')
        ->assertSee('3-week sets and reps rotation')
        ->assertSee('traffic-light food catalogue')
        ->assertSee('not a medical device');
});

test('the landing page makes no invented claims', function (string $claim) {
    $this->get(route('home'))->assertDontSee($claim, false);
})->with([
    '50,000',
    '50K+',
    '2,400',
    '4.9/5',
    'User Rating',
    'Trusted by fitness enthusiasts',
    'What our members say',
    'Choose your plan',
    'Billed monthly',
    'Up to 10 team members',
    'refund',
    'micronutrients',
    'wearables',
    'detects plateaus',
    'expert-designed',
    'GDPR compliant',
]);
