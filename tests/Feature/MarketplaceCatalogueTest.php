<?php

use App\Enums\ListingStatus;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\User;

test('minimum and maximum mileage filters include their boundaries and exclude other adverts', function () {
    $model = CarModel::factory()->create();
    $low = Listing::factory()->for($model)->create(['status' => ListingStatus::Published, 'mileage' => 100000]);
    $high = Listing::factory()->for($model)->create(['status' => ListingStatus::Published, 'mileage' => 150000]);
    Listing::factory()->for($model)->create(['status' => ListingStatus::Published, 'mileage' => 99999]);
    Listing::factory()->for($model)->create(['status' => ListingStatus::Published, 'mileage' => 150001]);

    $this->get(route('listings.index', ['min_mileage' => 100000, 'max_mileage' => 150000, 'sort' => 'mileage_asc']))
        ->assertOk()->assertViewHas('listings', fn ($listings): bool => $listings->modelKeys() === [$low->id, $high->id]);
});

test('invalid mileage ranges are rejected', function (array $filters, string $error) {
    $this->getJson(route('listings.index', $filters))->assertUnprocessable()->assertJsonValidationErrors($error);
})->with([
    [['min_mileage' => -1], 'min_mileage'],
    [['min_mileage' => 4294967296], 'min_mileage'],
    [['min_mileage' => 'invalid'], 'min_mileage'],
    [['min_mileage' => 150000, 'max_mileage' => 100000], 'max_mileage'],
]);

test('removing filter chips preserves unrelated filters and resets pagination', function () {
    $model = CarModel::factory()->create();
    $filters = ['make_id' => $model->make_id, 'car_model_ids' => [$model->id], 'fuel_type' => 'petrol', 'min_mileage' => 0, 'sort' => 'price_asc', 'page' => 2];

    $response = $this->get(route('listings.index', $filters))->assertOk();

    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $makeLabel = 'Remove Make: '.$model->make->name;
    $chipFilters = [];
    foreach ($document->getElementsByTagName('a') as $link) {
        $label = $link->getAttribute('aria-label');
        if (in_array($label, [$makeLabel, 'Remove Fuel: Petrol'], true)) {
            expect(parse_url($link->getAttribute('href'), PHP_URL_PATH))->toBe('/listings');
            parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY) ?? '', $query);
            $chipFilters[$label] = $query;
        }
    }

    expect($chipFilters)->toHaveCount(2);
    expect($chipFilters[$makeLabel])->toEqual(['min_mileage' => '0', 'fuel_type' => 'petrol', 'sort' => 'price_asc']);
    expect($chipFilters['Remove Fuel: Petrol'])->toEqual([
        'make_id' => (string) $model->make_id, 'car_model_ids' => [(string) $model->id],
        'min_mileage' => '0', 'sort' => 'price_asc',
    ]);
});

test('catalogue mileage filters retain clean URLs and pagination', function () {
    $model = CarModel::factory()->create();
    $seller = User::factory()->create();
    Listing::factory()->for($model)->for($seller, 'seller')->count(13)
        ->create(['status' => ListingStatus::Published, 'mileage' => 120000]);

    $this->get(route('listings.index', ['min_mileage' => 0, 'max_mileage' => '', 'q' => '', 'sort' => 'newest']))
        ->assertRedirect(route('listings.index', ['min_mileage' => 0]));
    $this->get(route('listings.index', ['min_mileage' => 100000, 'sort' => 'price_asc']))->assertOk()
        ->assertViewHas('listings', fn ($listings): bool => $listings->count() === 12
            && str_contains($listings->nextPageUrl(), 'min_mileage=100000')
            && str_contains($listings->nextPageUrl(), 'sort=price_asc'));
});

test('catalogue cards render vehicle specifications and escaped descriptions without exposing contact details', function () {
    $listing = Listing::factory()->create([
        'status' => ListingStatus::Published, 'published_at' => now()->subDays(3),
        'engine_capacity_cc' => 1600, 'description' => '<script>unsafe()</script>',
    ]);

    $this->get(route('listings.index'))->assertOk()
        ->assertSee($listing->production_year)->assertSee('1.6 L')->assertSee('Published')
        ->assertSee($listing->description)->assertDontSee($listing->description, false)
        ->assertDontSee($listing->contact_phone)->assertSee('id="catalogue-filters"', false)
        ->assertSee('Apply filters')->assertSee('Apply sort');
});
