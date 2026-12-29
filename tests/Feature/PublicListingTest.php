<?php

use App\Enums\FuelType;
use App\Enums\ListingStatus;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\ListingPriceChange;
use App\Models\Make;
use App\Models\User;

test('the homepage and catalogue show only published adverts to everyone', function () {
    $published = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => now()]);

    foreach ([ListingStatus::Draft, ListingStatus::Withdrawn, ListingStatus::Hidden, ListingStatus::Sold] as $status) {
        Listing::factory()->create(['status' => $status]);
    }

    $this->get(route('dashboard'))->assertOk()
        ->assertViewHas('listings', fn ($listings): bool => $listings->modelKeys() === [$published->id]);
    $this->actingAs(User::factory()->create())->get(route('listings.index'))->assertOk()
        ->assertViewHas('listings', fn ($listings): bool => $listings->modelKeys() === [$published->id]);
});

test('the catalogue combines vehicle price year mileage and enum filters', function () {
    $matching = Listing::factory()->create([
        'status' => ListingStatus::Published, 'published_at' => now(),
        'production_year' => 2018, 'mileage' => 150000, 'price_cents' => 1299950,
    ]);
    Listing::factory()->for($matching->carModel)->create([
        'status' => ListingStatus::Published, 'published_at' => now(), 'price_cents' => 2500000,
    ]);

    $this->get(route('listings.index', [
        'make_id' => $matching->make_id, 'car_model_ids' => [$matching->car_model_id],
        'min_year' => 2017, 'max_year' => 2019, 'min_price' => 12000, 'max_price' => 13000,
        'max_mileage' => 160000, 'fuel_type' => 'petrol', 'transmission' => 'manual', 'region' => 'vilnius',
    ]))->assertOk()->assertViewHas('listings', fn ($listings): bool => $listings->modelKeys() === [$matching->id]);
});

test('keyword search matches make model and description without exposing drafts', function (string $field) {
    $make = Make::factory()->create(['name' => $field === 'make' ? 'Searchable Make' : 'Manufacturer']);
    $model = CarModel::factory()->for($make)->create(['name' => $field === 'model' ? 'Searchable Model' : 'Vehicle']);
    $published = Listing::factory()->for($model)->create([
        'status' => ListingStatus::Published, 'published_at' => now(),
        'description' => $field === 'description' ? 'Searchable description' : 'Vehicle for sale',
    ]);
    Listing::factory()->for($model)->create(['description' => 'Searchable private advert']);

    $this->get(route('listings.index', ['q' => 'Searchable']))->assertOk()
        ->assertViewHas('listings', fn ($listings): bool => $listings->modelKeys() === [$published->id]);
})->with(['make', 'model', 'description']);

test('individual catalogue filters exclude adverts outside their limits', function (array $filters, array $otherAttributes) {
    $matching = Listing::factory()->create([
        'status' => ListingStatus::Published, 'published_at' => now(),
        'production_year' => 2018, 'price_cents' => 1299950, 'mileage' => 150000,
    ]);
    Listing::factory()->for($matching->carModel)->create(array_merge([
        'status' => ListingStatus::Published, 'published_at' => now(),
        'production_year' => 2018, 'price_cents' => 1299950, 'mileage' => 150000,
    ], $otherAttributes));

    $this->get(route('listings.index', $filters))->assertOk()
        ->assertViewHas('listings', fn ($listings): bool => $listings->modelKeys() === [$matching->id]);
})->with([
    'minimum year' => [['min_year' => 2018], ['production_year' => 2017]],
    'maximum year' => [['max_year' => 2018], ['production_year' => 2019]],
    'minimum price' => [['min_price' => 12000], ['price_cents' => 1199999]],
    'maximum price' => [['max_price' => 13000], ['price_cents' => 1300001]],
    'maximum mileage' => [['max_mileage' => 150000], ['mileage' => 150001]],
    'fuel' => [['fuel_type' => 'petrol'], ['fuel_type' => FuelType::Diesel]],
    'transmission' => [['transmission' => 'manual'], ['transmission' => 'automatic']],
    'county' => [['region' => 'vilnius'], ['region' => 'kaunas']],
]);

test('catalogue sorting uses the requested order', function (string $sort, bool $higherFirst) {
    $low = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => now(), 'price_cents' => 1000000, 'mileage' => 100000]);
    $high = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => now(), 'price_cents' => 2000000, 'mileage' => 200000]);
    $expected = $higherFirst ? [$high->id, $low->id] : [$low->id, $high->id];

    $this->get(route('listings.index', ['sort' => $sort]))->assertOk()
        ->assertViewHas('listings', fn ($listings): bool => $listings->modelKeys() === $expected);
})->with([['price_asc', false], ['price_desc', true], ['mileage_asc', false]]);

test('invalid public filter input is rejected', function (array $filters, string $error) {
    $this->getJson(route('listings.index', $filters))->assertUnprocessable()->assertJsonValidationErrors($error);
})->with([
    [['sort' => 'price_cents desc; drop table users'], 'sort'],
    [['fuel_type' => 'invalid'], 'fuel_type'],
    [['transmission' => 'invalid'], 'transmission'],
    [['region' => 'invalid'], 'region'],
    [['max_mileage' => -1], 'max_mileage'],
    [['min_price' => -1], 'min_price'],
    [['min_price' => 20000, 'max_price' => 10000], 'max_price'],
    [['min_year' => 2020, 'max_year' => 2018], 'max_year'],
    [['q' => ['invalid']], 'q'],
    [['page' => 0], 'page'],
]);

test('public model filters must match the selected make', function () {
    $model = CarModel::factory()->create();

    $this->getJson(route('listings.index', ['make_id' => Make::factory()->create()->id, 'car_model_ids' => [$model->id]]))
        ->assertUnprocessable()->assertJsonValidationErrors('car_model_ids.0');
});

test('catalogue pagination retains filters', function () {
    $model = CarModel::factory()->create();
    $seller = User::factory()->create();
    Listing::factory()->for($model)->for($seller, 'seller')->count(13)
        ->create(['status' => ListingStatus::Published, 'published_at' => now(), 'fuel_type' => FuelType::Petrol]);

    $this->get(route('listings.index', ['fuel_type' => 'petrol']))->assertOk()
        ->assertViewHas('listings', fn ($listings): bool => $listings->count() === 12 && str_contains($listings->nextPageUrl(), 'fuel_type=petrol'));
});

test('signed in advert details show seller contact specifications and asking price history', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => now(), 'vin' => 'WVWZZZ1KZ8W000001']);
    ListingPriceChange::factory()->for($listing)->create(['price_cents' => 1299950]);

    $this->actingAs(User::factory()->create())->get(route('listings.show', $listing->slug))->assertOk()
        ->assertSee($listing->contact_phone)->assertSee('href="tel:'.$listing->contact_phone.'"', false)
        ->assertSee($listing->vin)->assertSee('12 999.50')->assertDontSee('Sign in to see contact details')
        ->assertSee('Email address confirmed')->assertDontSee($listing->seller->email);
});

test('guest advert details show a sign in prompt without the seller phone or email', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published, 'contact_phone' => '+37061234567']);

    $this->get(route('listings.show', $listing->slug))->assertOk()
        ->assertSee('Sign in to see contact details')->assertSee('href="'.route('login').'"', false)
        ->assertDontSee($listing->contact_phone)->assertDontSee('href="tel:', false)
        ->assertDontSee($listing->seller->email);
});

test('signed in users can see seller contact before verifying their own email', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);

    $this->actingAs(User::factory()->unverified()->create())->get(route('listings.show', $listing->slug))->assertOk()
        ->assertSee($listing->contact_phone)->assertSee('href="tel:'.$listing->contact_phone.'"', false)
        ->assertDontSee('Sign in to see contact details')->assertDontSee($listing->seller->email);
});

test('unpublished detail pages return 404 publicly and allow owner and verified admin previews', function (ListingStatus $status) {
    $listing = Listing::factory()->create(['status' => $status]);

    $this->get(route('listings.show', $listing->slug))->assertNotFound();
    $this->actingAs(User::factory()->create())->get(route('listings.show', $listing->slug))->assertNotFound();
    $this->actingAs($listing->seller)->get(route('listings.show', $listing->slug))->assertOk()->assertSee('Private preview');
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('listings.show', $listing->slug))->assertOk();

    $admin = User::factory()->unverified()->create(['is_admin' => true]);
    $ownListing = Listing::factory()->for($admin, 'seller')->create(['status' => $status]);

    $this->actingAs($admin)->get(route('listings.show', $ownListing->slug))->assertOk()->assertSee('Private preview');
    $this->get(route('listings.show', $listing->slug))->assertNotFound();
})->with([ListingStatus::Draft, ListingStatus::Withdrawn, ListingStatus::Hidden, ListingStatus::Sold]);

test('public descriptions are escaped', function () {
    $listing = Listing::factory()->create([
        'status' => ListingStatus::Published, 'published_at' => now(),
        'description' => '<script>alert("unsafe")</script>',
    ]);

    $this->get(route('listings.show', $listing->slug))->assertOk()
        ->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert("unsafe")</script>', false);
});

test('the static creation route is not mistaken for an advert slug', function () {
    $this->actingAs(User::factory()->create())->get(route('listings.create'))->assertOk();
});

test('search URLs omit empty fields and default options', function () {
    $make = Make::factory()->create();

    $this->get(route('listings.index', [
        'q' => '', 'make_id' => $make->id, 'car_model_id' => '',
        'min_year' => '', 'max_year' => '', 'min_price' => '', 'max_price' => '',
        'max_mileage' => '', 'fuel_type' => '', 'transmission' => '', 'region' => '',
        'sort' => 'newest', 'page' => 1,
    ]))->assertRedirect(route('listings.index', ['make_id' => $make->id]));

    $this->get(route('listings.index', ['make_id' => $make->id]))->assertOk();
});

test('clearing all search fields redirects to the catalogue without a query string', function () {
    $this->get(route('listings.index', ['q' => '', 'make_id' => '', 'sort' => 'newest']))
        ->assertRedirect(route('listings.index'));
});

test('zero-valued price filters are preserved in clean search URLs', function () {
    $this->get(route('listings.index', ['max_price' => 0, 'q' => '', 'sort' => 'newest']))
        ->assertRedirect(route('listings.index', ['max_price' => 0]));

    $this->get(route('listings.index', ['max_price' => 0]))->assertOk();
});
