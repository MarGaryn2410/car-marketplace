<?php

use App\Enums\ListingStatus;
use App\Enums\VehicleCondition;
use App\Models\Listing;
use App\Services\AskingPriceEstimator;

function askingPositionSubject(int $price, array $prices): Listing
{
    $subject = Listing::factory()->create([
        'price_cents' => $price, 'status' => ListingStatus::Published,
        'production_year' => 2020, 'mileage' => 150000,
    ]);
    foreach ($prices as $comparablePrice) {
        Listing::factory()->for($subject->carModel)->create([
            'price_cents' => $comparablePrice, 'status' => ListingStatus::Published,
            'production_year' => 2020, 'mileage' => 150000,
        ]);
    }

    return $subject;
}

test('asking price positions include quartile boundaries in the middle range', function (int $price, string $state, int $difference, int $tenths) {
    $subject = askingPositionSubject($price, [800000, 900000, 1000000, 1100000, 1200000]);

    $position = (new AskingPriceEstimator)->estimate($subject)['price_position'];

    expect($position['state'])->toBe($state);
    expect($position['difference_cents'])->toBe($difference);
    expect($position['percentage_tenths'])->toBe($tenths);
    $this->get(route('listings.show', $subject->slug))->assertOk()
        ->assertSee('data-price-position="'.$state.'"', false)
        ->assertSee('Asking-price comparison, not a valuation.');
})->with([
    'below' => [899999, 'below', -100001, -100],
    'exact lower quartile' => [900000, 'within', -100000, -100],
    'exact median' => [1000000, 'within', 0, 0],
    'exact upper quartile' => [1100000, 'within', 100000, 100],
    'above' => [1100001, 'above', 100001, 100],
]);

test('price differences are displayed in euros and percentages rounded to one decimal', function (int $price, string $text) {
    $subject = askingPositionSubject($price, [1600000, 1700000, 1750000, 1800000, 1900000]);

    $this->get(route('listings.show', $subject->slug))->assertOk()->assertSee($text);
})->with([
    [1800000, '+€500.00 / +2.9%'],
    [1700000, '-€500.00 / -2.9%'],
    [1750000, '€0.00 / 0.0%'],
]);

test('range bars handle identical comparison prices and extreme asking prices', function (int $price, string $state) {
    $subject = askingPositionSubject($price, [1000000, 1000000, 1000000, 1000000, 1000000]);

    $position = (new AskingPriceEstimator)->estimate($subject)['price_position'];

    expect($position['state'])->toBe($state);
    foreach (['lower_percent', 'upper_percent', 'median_percent', 'asking_percent'] as $key) {
        expect($position[$key])->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(100);
    }
    $this->get(route('listings.show', $subject->slug))->assertOk()->assertSee('role="img"', false);
})->with([[1000000, 'within'], [1, 'below'], [1000000000, 'above']]);

test('no price position is shown without a sufficient comparison sample', function () {
    $subject = askingPositionSubject(1000000, [900000, 1000000, 1100000, 1200000]);

    expect((new AskingPriceEstimator)->estimate($subject)['price_position'])->toBeNull();
    $this->get(route('listings.show', $subject->slug))->assertOk()->assertDontSee('data-price-position=', false);
});

test('percentage rounding handles half steps symmetrically', function (int $price, int $tenths, string $text) {
    $subject = askingPositionSubject($price, [2000, 2000, 2000, 2000, 2000]);

    expect((new AskingPriceEstimator)->estimate($subject)['price_position']['percentage_tenths'])->toBe($tenths);
    $this->get(route('listings.show', $subject->slug))->assertOk()->assertSee($text);
})->with([
    [2001, 1, '+€0.01 / +0.1%'],
    [1999, -1, '-€0.01 / -0.1%'],
]);

test('damaged adverts show no price-position bar even when comparable adverts exist', function () {
    $subject = askingPositionSubject(1000000, [800000, 900000, 1000000, 1100000, 1200000]);
    $subject->condition = VehicleCondition::Damaged;
    $subject->save();

    expect((new AskingPriceEstimator)->estimate($subject)['price_position'])->toBeNull();
    $this->get(route('listings.show', $subject->slug))->assertOk()->assertDontSee('data-price-position=', false);
});
