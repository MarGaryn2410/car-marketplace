<?php

use App\Enums\ListingStatus;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\Make;

test('one selected model excludes other models and makes', function () {
    $model = CarModel::factory()->create();
    $matching = Listing::factory()->for($model)->create(['status' => ListingStatus::Published]);
    Listing::factory()->for(CarModel::factory()->for($model->make)->create())->create(['status' => ListingStatus::Published]);
    Listing::factory()->create(['status' => ListingStatus::Published]);

    $this->get(route('listings.index', ['make_id' => $model->make_id, 'car_model_ids' => [$model->id]]))
        ->assertOk()->assertViewHas('listings', fn ($adverts): bool => $adverts->modelKeys() === [$matching->id]);
});

test('several selected models include either model while keeping other filters and publication restrictions', function () {
    $make = Make::factory()->create();
    $models = CarModel::factory()->for($make)->count(3)->create();
    $first = Listing::factory()->for($models[0])->create(['status' => ListingStatus::Published, 'price_cents' => 100000]);
    $second = Listing::factory()->for($models[1])->create(['status' => ListingStatus::Published, 'price_cents' => 200000]);
    Listing::factory()->for($models[2])->create(['status' => ListingStatus::Published, 'price_cents' => 150000]);
    Listing::factory()->for($models[0])->create(['price_cents' => 100000]);
    Listing::factory()->for($models[1])->create(['status' => ListingStatus::Published, 'price_cents' => 300000]);
    Listing::factory()->create(['status' => ListingStatus::Published, 'price_cents' => 100000]);

    $this->get(route('listings.index', [
        'make_id' => $make->id, 'car_model_ids' => [$models[0]->id, $models[1]->id],
        'max_price' => 2000, 'sort' => 'price_asc',
    ]))->assertOk()->assertViewHas('listings', fn ($adverts): bool => $adverts->modelKeys() === [$first->id, $second->id]);
});

test('new model arrays require an explicitly selected make', function () {
    $model = CarModel::factory()->create();

    $this->getJson(route('listings.index', ['car_model_ids' => [$model->id]]))
        ->assertUnprocessable()->assertJsonValidationErrors('make_id');
});

test('every selected model must belong to the chosen make', function () {
    $model = CarModel::factory()->create();
    $foreign = CarModel::factory()->create();

    $this->getJson(route('listings.index', [
        'make_id' => $model->make_id, 'car_model_ids' => [$model->id, $foreign->id],
    ]))->assertUnprocessable()->assertJsonValidationErrors('car_model_ids.1');
});

test('ten model ids are accepted and eleven are rejected', function () {
    $make = Make::factory()->create();
    $models = CarModel::factory()->for($make)->count(11)->create();

    $this->get(route('listings.index', ['make_id' => $make->id, 'car_model_ids' => $models->take(10)->modelKeys()]))
        ->assertOk();
    $this->getJson(route('listings.index', ['make_id' => $make->id, 'car_model_ids' => $models->modelKeys()]))
        ->assertUnprocessable()->assertJsonValidationErrors('car_model_ids');
});

test('duplicate values cannot bypass the ten submitted ids limit', function () {
    $model = CarModel::factory()->create();

    $this->getJson(route('listings.index', ['make_id' => $model->make_id, 'car_model_ids' => array_fill(0, 11, $model->id)]))
        ->assertUnprocessable()->assertJsonValidationErrors('car_model_ids');
});

test('malformed or missing model ids are rejected', function (mixed $ids, string $error) {
    $make = Make::factory()->create();

    $this->getJson(route('listings.index', ['make_id' => $make->id, 'car_model_ids' => $ids]))
        ->assertUnprocessable()->assertJsonValidationErrors($error);
})->with([
    'scalar instead of array' => ['invalid', 'car_model_ids'],
    'nonexistent model' => [[999999], 'car_model_ids.0'],
    'noninteger value' => [['invalid'], 'car_model_ids.0'],
    'nested array' => [[[1]], 'car_model_ids.0'],
    'negative id' => [[-1], 'car_model_ids.0'],
]);

test('canonical redirects sort and deduplicate models while removing empty and unknown parameters without looping', function () {
    $make = Make::factory()->create();
    $models = CarModel::factory()->for($make)->count(2)->create();

    $response = $this->get(route('listings.index', [
        'make_id' => $make->id, 'car_model_ids' => [$models[1]->id, '', $models[0]->id, $models[1]->id],
        'q' => '', 'min_price' => 0, 'region' => '', 'sort' => 'newest', 'page' => 1, 'unknown' => 'discard',
    ]))->assertRedirect();

    $redirectUrl = $response->headers->get('Location');
    expect(parse_url($redirectUrl, PHP_URL_PATH))->toBe('/listings');
    parse_str(parse_url($redirectUrl, PHP_URL_QUERY) ?? '', $redirectFilters);
    expect($redirectFilters)->toEqual([
        'make_id' => (string) $make->id, 'car_model_ids' => [(string) $models[0]->id, (string) $models[1]->id],
        'min_price' => '0',
    ]);
    $this->get($redirectUrl)->assertOk()
        ->assertViewHas('filters', fn (array $filters): bool => $filters['car_model_ids'] === [$models[0]->id, $models[1]->id]
            && ! array_key_exists('car_model_id', $filters) && ! array_key_exists('page', $filters));
});

test('nonsequential model array keys redirect to a canonical list', function () {
    $model = CarModel::factory()->create();

    $this->get(route('listings.index', ['make_id' => $model->make_id, 'car_model_ids' => ['chosen' => $model->id]]))
        ->assertRedirect(route('listings.index', ['make_id' => $model->make_id, 'car_model_ids' => [$model->id]]));
});

test('empty model arrays are removed without requiring a make', function () {
    $this->get(route('listings.index', ['car_model_ids' => ['', ''], 'q' => '', 'sort' => 'newest']))
        ->assertRedirect(route('listings.index'));
    $this->get(route('listings.index'))->assertOk()->assertViewHas('filters', []);
});

test('legacy single model links redirect to the new array format with or without an explicit make', function (bool $includeMake) {
    $model = CarModel::factory()->create();
    $listing = Listing::factory()->for($model)->create(['status' => ListingStatus::Published]);
    $legacy = ['car_model_id' => $model->id];
    if ($includeMake) {
        $legacy['make_id'] = $model->make_id;
    }
    $canonical = ['make_id' => $model->make_id, 'car_model_ids' => [$model->id]];

    $this->get(route('listings.index', $legacy))->assertRedirect(route('listings.index', $canonical));
    $this->get(route('listings.index', $canonical))->assertOk()
        ->assertViewHas('listings', fn ($adverts): bool => $adverts->modelKeys() === [$listing->id]);
})->with([true, false]);

test('legacy model links still reject a conflicting make', function () {
    $model = CarModel::factory()->create();

    $this->getJson(route('listings.index', ['make_id' => Make::factory()->create()->id, 'car_model_id' => $model->id]))
        ->assertUnprocessable()->assertJsonValidationErrors('car_model_ids.0');
});

test('new arrays take precedence when both model parameter formats are present', function () {
    $model = CarModel::factory()->create();
    $legacy = CarModel::factory()->create();
    $canonical = ['make_id' => $model->make_id, 'car_model_ids' => [$model->id]];

    $this->get(route('listings.index', $canonical + ['car_model_id' => $legacy->id]))
        ->assertRedirect(route('listings.index', $canonical));
    $this->get(route('listings.index', $canonical))->assertOk();
});

test('pagination retains the model array and other filters without a canonical redirect loop', function () {
    $make = Make::factory()->create();
    $models = CarModel::factory()->for($make)->count(2)->create();
    Listing::factory()->for($models[0])->count(7)->create(['status' => ListingStatus::Published]);
    Listing::factory()->for($models[1])->count(6)->create(['status' => ListingStatus::Published]);
    $filters = ['make_id' => $make->id, 'car_model_ids' => $models->modelKeys(), 'fuel_type' => 'petrol'];

    $response = $this->get(route('listings.index', $filters))->assertOk();
    $paginator = $response->viewData('listings');
    $nextUrl = $paginator->nextPageUrl();
    parse_str(parse_url($nextUrl, PHP_URL_QUERY), $nextFilters);

    expect($paginator->total())->toBe(13);
    expect($nextFilters)->toMatchArray([
        'make_id' => (string) $make->id, 'car_model_ids' => array_map('strval', $models->modelKeys()),
        'fuel_type' => 'petrol', 'page' => '2',
    ]);
    $this->get($nextUrl)->assertOk()->assertViewHas('listings', fn ($page): bool => $page->currentPage() === 2 && $page->count() === 1);
});

test('the homepage redirects array searches directly to the canonical catalogue', function () {
    $make = Make::factory()->create();
    $models = CarModel::factory()->for($make)->count(2)->create();
    $canonical = ['make_id' => $make->id, 'car_model_ids' => $models->modelKeys()];

    $this->get(route('dashboard', ['make_id' => $make->id, 'car_model_ids' => [$models[1]->id, $models[0]->id]]))
        ->assertRedirect(route('listings.index', $canonical));
    $this->get(route('listings.index', $canonical))->assertOk();
});
