<?php

use App\Enums\FuelType;
use App\Enums\ListingStatus;
use App\Enums\Transmission;
use App\Enums\VehicleCondition;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\Make;
use App\Services\AskingPriceEstimator;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-07 12:00:00'));
});

/**
 * @param  array<string, mixed>  $overrides
 */
function priceEstimationSubject(array $overrides = []): Listing
{
    return Listing::factory()->create(array_merge([
        'status' => ListingStatus::Published, 'published_at' => now(),
        'production_year' => 2018, 'mileage' => 100000, 'price_cents' => 5000000,
    ], $overrides));
}

/**
 * @param  array<string, mixed>  $overrides
 */
function priceEstimationComparable(Listing $subject, int $price, array $overrides = []): Listing
{
    return Listing::factory()->for($subject->carModel)->for($subject->seller, 'seller')
        ->create(array_merge([
            'status' => ListingStatus::Published, 'published_at' => now(),
            'production_year' => $subject->production_year, 'mileage' => $subject->mileage,
            'price_cents' => $price,
        ], $overrides));
}

test('the estimator calculates reproducible median and middle-price quartiles in cents', function (array $prices, int $median, int $lower, int $upper) {
    $subject = priceEstimationSubject();

    foreach ($prices as $price) {
        priceEstimationComparable($subject, $price);
    }

    $estimate = (new AskingPriceEstimator)->estimate($subject);

    expect($estimate['available'])->toBeTrue();
    expect($estimate['comparable_count'])->toBe(count($prices));
    expect($estimate['median_cents'])->toBe($median);
    expect($estimate['lower_quartile_cents'])->toBe($lower);
    expect($estimate['upper_quartile_cents'])->toBe($upper);
    expect($estimate['widened'])->toBeFalse();
    expect($estimate['comparable_ids'])->not->toContain($subject->id);
})->with([
    'odd sample' => [[1000000, 1100000, 1200000, 1300000, 1400000], 1200000, 1100000, 1300000],
    'even sample' => [[1000000, 1100000, 1200000, 1300000, 1400000, 1500000], 1250000, 1125000, 1375000],
    'fractional cents rounded' => [[100, 101, 102, 103, 104, 105], 103, 101, 104],
    'one extreme price' => [[1000000, 1100000, 1200000, 1300000, 99999999], 1200000, 1100000, 1300000],
]);

test('insufficient samples do not produce an estimate', function () {
    $subject = priceEstimationSubject();

    foreach ([1000000, 1100000, 1200000, 1300000] as $price) {
        priceEstimationComparable($subject, $price);
    }

    $estimate = (new AskingPriceEstimator)->estimate($subject);

    expect($estimate['available'])->toBeFalse();
    expect($estimate['reason'])->toBe('insufficient_data');
    expect($estimate['comparable_count'])->toBe(4);
    expect($estimate['median_cents'])->toBeNull();
    expect($estimate['lower_quartile_cents'])->toBeNull();
});

test('the year and mileage window widens once when the initial sample is too small', function () {
    $subject = priceEstimationSubject();

    foreach ([1000000, 1100000, 1200000, 1300000] as $price) {
        priceEstimationComparable($subject, $price);
    }

    priceEstimationComparable($subject, 1400000, ['production_year' => 2016, 'mileage' => 125000]);
    $estimate = (new AskingPriceEstimator)->estimate($subject);

    expect($estimate['available'])->toBeTrue();
    expect($estimate['widened'])->toBeTrue();
    expect($estimate['year_from'])->toBe(2016);
    expect($estimate['year_to'])->toBe(2020);
    expect($estimate['mileage_from'])->toBe(70000);
    expect($estimate['mileage_to'])->toBe(130000);
});

test('a sufficient initial sample is not diluted by the wider window', function () {
    $subject = priceEstimationSubject();

    foreach ([1000000, 1100000, 1200000, 1300000, 1400000] as $price) {
        priceEstimationComparable($subject, $price);
    }

    $outside = priceEstimationComparable($subject, 99999999, ['production_year' => 2016, 'mileage' => 125000]);
    $estimate = (new AskingPriceEstimator)->estimate($subject);

    expect($estimate['widened'])->toBeFalse();
    expect($estimate['comparable_count'])->toBe(5);
    expect($estimate['comparable_ids'])->not->toContain($outside->id);
});

test('ineligible adverts do not complete an otherwise insufficient comparison sample', function (array $overrides) {
    $subject = priceEstimationSubject();

    foreach ([1000000, 1100000, 1200000, 1300000] as $price) {
        priceEstimationComparable($subject, $price);
    }

    $excluded = priceEstimationComparable($subject, 99999999, $overrides);
    $estimate = (new AskingPriceEstimator)->estimate($subject);

    expect($estimate['available'])->toBeFalse();
    expect($estimate['comparable_count'])->toBe(4);
    expect($estimate['comparable_ids'])->not->toContain($excluded->id);
})->with([
    'draft' => [['status' => ListingStatus::Draft]],
    'sold' => [['status' => ListingStatus::Sold]],
    'withdrawn' => [['status' => ListingStatus::Withdrawn]],
    'hidden' => [['status' => ListingStatus::Hidden]],
    'damaged' => [['condition' => VehicleCondition::Damaged]],
    'older year' => [['production_year' => 2015]],
    'newer year' => [['production_year' => 2021]],
    'lower mileage' => [['mileage' => 69999]],
    'higher mileage' => [['mileage' => 130001]],
    'zero asking price' => [['price_cents' => 0]],
]);

test('comparables must match both make and model', function (bool $differentMake) {
    $subject = priceEstimationSubject();

    foreach ([1000000, 1100000, 1200000, 1300000] as $price) {
        priceEstimationComparable($subject, $price);
    }

    $overrides = $differentMake
        ? ['make_id' => Make::factory()->create()->id]
        : ['car_model_id' => CarModel::factory()->for($subject->make)->create()->id];
    priceEstimationComparable($subject, 99999999, $overrides);

    expect((new AskingPriceEstimator)->estimate($subject)['available'])->toBeFalse();
})->with(['make' => true, 'model' => false]);

test('fuel and transmission are optional narrowing and are not relaxed when samples are small', function (array $variant) {
    $subject = priceEstimationSubject();

    foreach ([1000000, 1100000, 1200000, 1300000] as $price) {
        priceEstimationComparable($subject, $price);
    }

    priceEstimationComparable($subject, 1400000, $variant);
    $estimator = new AskingPriceEstimator;
    $broad = $estimator->estimate($subject);
    $narrowed = $estimator->estimate($subject, true);

    expect($broad['available'])->toBeTrue();
    expect($narrowed['available'])->toBeFalse();
    expect($narrowed['comparable_count'])->toBe(4);
})->with([
    [['fuel_type' => FuelType::Diesel]],
    [['transmission' => Transmission::Automatic]],
]);

test('known VIN duplicates use one recent observation and the subject VIN is excluded', function () {
    $subject = priceEstimationSubject(['vin' => 'WVWZZZ1KZ8W000001']);

    foreach ([1100000, 1200000, 1300000, 1400000] as $price) {
        priceEstimationComparable($subject, $price);
    }

    $sameCar = priceEstimationComparable($subject, 100, ['vin' => 'wvwzzz1kz8w000001']);
    $older = priceEstimationComparable($subject, 1000000, ['vin' => 'WVWZZZ1KZ8W000002', 'published_at' => '2026-01-01 00:00:00']);
    $newer = priceEstimationComparable($subject, 2000000, ['vin' => 'WVWZZZ1KZ8W000002', 'published_at' => '2026-02-01 00:00:00', 'price_changed_at' => '2026-11-07 00:00:00']);
    $estimate = (new AskingPriceEstimator)->estimate($subject);

    expect($estimate['comparable_count'])->toBe(5);
    expect($estimate['median_cents'])->toBe(1300000);
    expect($estimate['comparable_ids'])->toContain($newer->id)->not->toContain($older->id, $sameCar->id);
});

test('deleted adverts are excluded and old price-history rows do not count as extra comparables', function () {
    $subject = priceEstimationSubject();

    foreach ([1000000, 1100000, 1200000, 1300000] as $price) {
        $candidate = priceEstimationComparable($subject, $price);
        $candidate->priceChanges()->create(['price_cents' => 99999999, 'recorded_at' => now()->subDay()]);
    }

    priceEstimationComparable($subject, 1400000)->delete();
    $estimate = (new AskingPriceEstimator)->estimate($subject);

    expect($estimate['available'])->toBeFalse();
    expect($estimate['comparable_count'])->toBe(4);
});

test('low mileage and early production years have nonnegative sensible window bounds', function () {
    $subject = priceEstimationSubject(['production_year' => 1900, 'mileage' => 0]);

    foreach ([1000000, 1100000, 1200000, 1300000, 1400000] as $price) {
        priceEstimationComparable($subject, $price, ['mileage' => 15000]);
    }

    $estimate = (new AskingPriceEstimator)->estimate($subject);

    expect($estimate['available'])->toBeTrue();
    expect($estimate['year_from'])->toBe(1900);
    expect($estimate['mileage_from'])->toBe(0);
    expect($estimate['mileage_to'])->toBe(15000);
});

test('damaged subjects do not receive a normal-condition price estimate', function () {
    $subject = priceEstimationSubject(['condition' => VehicleCondition::Damaged]);

    $estimate = (new AskingPriceEstimator)->estimate($subject);

    expect($estimate['available'])->toBeFalse();
    expect($estimate['reason'])->toBe('damaged_vehicle');
});

test('candidate caps are disclosed and retain the most recently observed adverts', function () {
    config(['marketplace.price_estimation.maximum_candidates' => 5]);
    $subject = priceEstimationSubject();
    $oldest = priceEstimationComparable($subject, 1000000, ['published_at' => '2026-01-01 00:00:00']);

    foreach ([1100000, 1200000, 1300000, 1400000, 1500000] as $price) {
        priceEstimationComparable($subject, $price);
    }

    $estimate = (new AskingPriceEstimator)->estimate($subject);

    expect($estimate['sample_limited'])->toBeTrue();
    expect($estimate['comparable_count'])->toBe(5);
    expect($estimate['median_cents'])->toBe(1300000);
    expect($estimate['comparable_ids'])->not->toContain($oldest->id);
});

test('public detail pages show estimates and support optional variant narrowing', function () {
    $subject = priceEstimationSubject();

    foreach ([1000000, 1100000, 1200000, 1300000] as $price) {
        priceEstimationComparable($subject, $price);
    }

    priceEstimationComparable($subject, 1400000, ['fuel_type' => FuelType::Diesel]);

    $this->get(route('listings.show', $subject->slug))->assertOk()
        ->assertSee('Market asking-price estimate')->assertSee('12 000.00')
        ->assertViewHas('estimate', fn (array $estimate): bool => $estimate['available']);
    $this->get(route('listings.show', ['listing' => $subject->slug, 'narrow_variants' => 1]))->assertOk()
        ->assertSee('Not enough comparable adverts yet.')
        ->assertViewHas('estimate', fn (array $estimate): bool => $estimate['narrow_variants'] && ! $estimate['available']);
    $this->getJson(route('listings.show', ['listing' => $subject->slug, 'narrow_variants' => 'invalid']))
        ->assertUnprocessable()->assertJsonValidationErrors('narrow_variants');
});
