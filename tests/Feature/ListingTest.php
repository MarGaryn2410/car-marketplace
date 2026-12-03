<?php

use App\Enums\BodyType;
use App\Enums\FuelType;
use App\Enums\ListingStatus;
use App\Enums\Region;
use App\Enums\Transmission;
use App\Enums\VehicleCondition;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\Make;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

test('listings default to drafts and belong to a seller make and model', function () {
    $listing = Listing::factory()->create()->fresh();

    expect($listing->status)->toBe(ListingStatus::Draft);
    expect($listing->published_at)->toBeNull();
    expect($listing->vin)->toBeNull();
    expect($listing->engine_power_kw)->toBeNull();
    expect($listing->engine_capacity_cc)->toBeNull();
    expect($listing->technical_inspection_valid_until)->toBeNull();
    expect($listing->fuel_type)->toBe(FuelType::Petrol);
    expect($listing->transmission)->toBe(Transmission::Manual);
    expect($listing->body_type)->toBe(BodyType::Hatchback);
    expect($listing->condition)->toBe(VehicleCondition::Used);
    expect($listing->region)->toBe(Region::Vilnius);
    expect($listing->carModel->make_id)->toBe($listing->make_id);
    expect($listing->seller->listings->modelKeys())->toBe([$listing->id]);
    expect($listing->make->listings->modelKeys())->toBe([$listing->id]);
    expect($listing->carModel->listings->modelKeys())->toBe([$listing->id]);
});

test('listing prices preserve exact euro cents', function () {
    $listing = Listing::factory()->create(['price_cents' => 1299950]);

    expect($listing->fresh()->price_cents)->toBe(1299950);
});

test('listing slugs use make model year and a suffix and stay unchanged after edits', function () {
    $make = Make::factory()->create(['name' => 'Volkswagen']);
    $carModel = CarModel::factory()->for($make)->create(['name' => 'Golf']);
    $listing = Listing::factory()->for($carModel)->create(['production_year' => 2018]);
    $originalSlug = $listing->slug;

    expect($originalSlug)->toStartWith('volkswagen-golf-2018-');
    expect(strlen($originalSlug))->toBe(strlen('volkswagen-golf-2018-') + 6);

    $listing->update(['production_year' => 2019, 'price_cents' => 1500000]);

    expect($listing->fresh()->slug)->toBe($originalSlug);
});

test('duplicate listing slugs are rejected by the database', function () {
    $listing = Listing::factory()->create();
    $attributes = $listing->getRawOriginal();
    unset($attributes['id']);

    expect(fn () => DB::table('listings')->insert($attributes))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('listing parent records cannot be deleted while referenced', function (string $relationship) {
    $listing = Listing::factory()->create();
    $parent = $listing->{$relationship};

    expect(fn () => $parent->delete())->toThrow(QueryException::class);

    $this->assertModelExists($parent);
    $this->assertModelExists($listing);
})->with(['seller', 'make', 'carModel']);

test('listings cannot reference missing parent records', function (string $foreignKey) {
    $listing = Listing::factory()->create();
    $attributes = $listing->getRawOriginal();
    unset($attributes['id']);
    $attributes['slug'] .= '-missing-parent';
    $attributes[$foreignKey] = 999999;

    expect(fn () => DB::table('listings')->insert($attributes))->toThrow(QueryException::class);
})->with(['seller_id', 'make_id', 'car_model_id']);

test('bulk listing edits cannot change ownership slug or publication state', function () {
    $listing = Listing::factory()->create()->fresh();
    $originalSellerId = $listing->seller_id;
    $originalSlug = $listing->slug;

    $listing->fill([
        'seller_id' => 999999,
        'slug' => 'replacement-slug',
        'status' => ListingStatus::Published,
        'published_at' => now(),
    ])->save();

    $listing->refresh();

    expect($listing->seller_id)->toBe($originalSellerId);
    expect($listing->slug)->toBe($originalSlug);
    expect($listing->status)->toBe(ListingStatus::Draft);
    expect($listing->published_at)->toBeNull();
});

test('a vehicle VIN can appear on more than one listing', function () {
    $carModel = CarModel::factory()->create();

    Listing::factory()->for($carModel)->count(2)->create(['vin' => 'WVWZZZ1KZ8W000001']);

    $this->assertDatabaseCount('listings', 2);
});

test('unknown listing enum values are rejected before saving', function (string $attribute) {
    $listing = Listing::factory()->create()->refresh();
    $originalValue = $listing->getRawOriginal($attribute);

    expect(fn () => $listing->setAttribute($attribute, 'invalid-value'))
        ->toThrow(ValueError::class);

    $this->assertDatabaseHas('listings', ['id' => $listing->id, $attribute => $originalValue]);
})->with(['fuel_type', 'transmission', 'body_type', 'condition', 'region', 'status']);
