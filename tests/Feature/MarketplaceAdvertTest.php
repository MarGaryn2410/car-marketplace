<?php

use App\Enums\ListingStatus;
use App\Enums\VehicleCondition;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

test('advert details link breadcrumbs to make and model filters and disclose seller supplied details', function () {
    $seller = User::factory()->create(['name' => '<script>seller()</script>', 'created_at' => '2024-02-01']);
    $listing = Listing::factory()->for($seller, 'seller')->create([
        'status' => ListingStatus::Published, 'vin' => 'WVWZZZ1KZ8W000001',
        'description' => '<script>description()</script>', 'engine_capacity_cc' => 1600,
        'created_at' => '2026-01-02', 'price_changed_at' => '2026-02-03',
    ]);

    $this->get(route('listings.show', $listing->slug))
        ->assertSee('href="'.e(route('listings.index', ['make_id' => $listing->make_id])).'"', false)
        ->assertSee('href="'.e(route('listings.index', ['make_id' => $listing->make_id, 'car_model_id' => $listing->car_model_id])).'"', false)
        ->assertSee('Details supplied by the seller')->assertSee('Copy VIN')->assertSee($listing->vin)
        ->assertSee('1600 cm³')->assertSee('Read more')->assertSee('Show all')
        ->assertSee('2024-02')->assertSee('2026-01-02')->assertSee('2026-02-03')
        ->assertSee($seller->name)->assertDontSee($seller->name, false)
        ->assertSee($listing->description)->assertDontSee($listing->description, false)
        ->assertDontSee('Last photo check')->assertDontSee('Vehicle verified');
});

test('seller summary counts only published adverts and counts users saving this advert', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);
    Listing::factory()->for($listing->seller, 'seller')->create(['status' => ListingStatus::Published]);
    foreach ([ListingStatus::Draft, ListingStatus::Hidden, ListingStatus::Sold, ListingStatus::Withdrawn] as $status) {
        Listing::factory()->for($listing->seller, 'seller')->create(['status' => $status]);
    }
    $users = User::factory()->count(2)->create();
    $listing->favoritedBy()->attach($users->modelKeys());

    $this->get(route('listings.show', $listing->slug))
        ->assertViewHas('listing', fn (Listing $advert): bool => $advert->favorited_by_count === 2
            && $advert->seller->published_listings_count === 2)
        ->assertSee('Saved by')->assertSee('2 users')->assertSee('Member since')
        ->assertDontSee($users->first()->email);
});

test('other seller adverts are published only exclude the subject and are limited newest first', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);
    $others = Listing::factory()->for($listing->seller, 'seller')->count(4)
        ->create(['status' => ListingStatus::Published, 'published_at' => now()->startOfSecond()]);
    $private = [];
    foreach ([ListingStatus::Draft, ListingStatus::Hidden, ListingStatus::Sold, ListingStatus::Withdrawn] as $status) {
        $private[] = Listing::factory()->for($listing->seller, 'seller')->create(['status' => $status]);
    }
    $unrelated = Listing::factory()->create(['status' => ListingStatus::Published]);
    $viewer = User::factory()->create();
    $viewer->favoriteListings()->attach($others->last());

    $response = $this->actingAs($viewer)->get(route('listings.show', $listing->slug))
        ->assertViewHas('sellerListings', fn ($adverts): bool => $adverts->modelKeys() === $others->reverse()->take(3)->values()->modelKeys())
        ->assertViewHas('sellerFavoriteIds', [$others->last()->id])
        ->assertSee('More from this seller')
        ->assertSee('action="'.route('favorites.destroy', $others->last()->slug).'"', false)
        ->assertDontSee(route('listings.show', $others->first()->slug))
        ->assertDontSee(route('listings.show', $unrelated->slug));

    foreach ($private as $advert) {
        $response->assertDontSee(route('listings.show', $advert->slug));
    }
});

test('an advert with no other published seller adverts has no related adverts row or VIN control', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published, 'vin' => null]);

    $this->get(route('listings.show', $listing->slug))
        ->assertSee('No photo supplied')->assertSee('No price changes recorded')
        ->assertDontSee('More from this seller')->assertDontSee('Copy VIN')
        ->assertDontSee('Full-screen view');
});

test('gallery exposes ordered large conversions with thumbnails and a full screen control', function () {
    Storage::fake('public');
    config(['media-library.image_driver' => 'gd', 'media-library.image_optimizers' => []]);
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);
    $first = $listing->addPhoto(UploadedFile::fake()->image('first.jpg'))->fresh();
    $second = $listing->addPhoto(UploadedFile::fake()->image('second.jpg'))->fresh();
    $first->order_column = 2;
    $first->save();
    $second->order_column = 1;
    $second->save();

    $this->get(route('listings.show', $listing->slug))
        ->assertSeeInOrder([$second->getUrl('large'), $first->getUrl('large')])
        ->assertSee('Full-screen view')->assertSee('aria-label="Show photo 2"', false)
        ->assertSee('aria-label="Full-screen vehicle photographs"', false)
        ->assertSee('aria-label="Full-screen photo thumbnails"', false)
        ->assertSee('aria-label="Show full-screen photo 2"', false)
        ->assertSee('aria-label="Full-screen advert and seller"', false)
        ->assertSee(' of 2')->assertDontSee($first->getUrl())->assertDontSee($second->getUrl());
});

test('the full screen seller panel hides contact from guests and escapes seller names', function () {
    Storage::fake('public');
    config(['media-library.image_driver' => 'gd', 'media-library.image_optimizers' => []]);
    $seller = User::factory()->create(['name' => '<script>gallerySeller()</script>']);
    $listing = Listing::factory()->for($seller, 'seller')->create([
        'status' => ListingStatus::Published, 'price_cents' => 750000,
        'contact_phone' => '+37061234567',
    ]);
    $photo = $listing->addPhoto(UploadedFile::fake()->image('car.jpg'))->fresh();

    $response = $this->get(route('listings.show', $listing->slug));

    $response->assertSee('Full-screen view');
    $viewer = Str::between($response->getContent(), '<dialog', '</dialog>');
    expect($viewer)->toContain(e($seller->name), '€7 500.00', 'Member since', 'Published adverts',
        'Sign in to see contact details', route('login'), $photo->getUrl('large'))
        ->not->toContain($seller->name, $seller->email, $listing->contact_phone, 'href="tel:', $photo->getUrl());
});

test('the full screen seller panel shows phone to signed in users without exposing email', function () {
    Storage::fake('public');
    config(['media-library.image_driver' => 'gd', 'media-library.image_optimizers' => []]);
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);
    $listing->addPhoto(UploadedFile::fake()->image('car.jpg'));

    $response = $this->actingAs(User::factory()->unverified()->create())
        ->get(route('listings.show', $listing->slug));

    $response->assertSee('Full-screen view');
    $viewer = Str::between($response->getContent(), '<dialog', '</dialog>');
    expect($viewer)->toContain('href="tel:'.$listing->contact_phone.'"', e($listing->seller->name))
        ->not->toContain($listing->seller->email, 'Sign in to see contact details');
    $response->assertDontSee('aria-label="Previous photo"', false)
        ->assertDontSee('aria-label="Next full-screen photo"', false);
});

test('comparison modal and full panel use the same asking price position', function (int $price, string $headline, string $state, string $difference) {
    $listing = Listing::factory()->create([
        'status' => ListingStatus::Published, 'price_cents' => $price,
        'production_year' => 2020, 'mileage' => 150000,
    ]);
    foreach ([800000, 900000, 1000000, 1100000, 1200000] as $comparablePrice) {
        Listing::factory()->for($listing->carModel)->create([
            'status' => ListingStatus::Published, 'price_cents' => $comparablePrice,
            'production_year' => 2020, 'mileage' => 150000,
        ]);
    }

    $response = $this->get(route('listings.show', $listing->slug))
        ->assertSee($headline)->assertSee($difference)
        ->assertSee('aria-label="market comparison"', false)
        ->assertSee('id="price-estimate"', false)->assertSee('Lower quartile')->assertSee('Upper quartile')
        ->assertSee('Equipment, condition and history can explain differences between asking prices.')
        ->assertSee('Asking-price comparison, not a valuation.');

    expect(substr_count($response->getContent(), 'data-price-position="'.$state.'"'))->toBe(2);
})->with([
    'below' => [800000, "Below the market's middle range", 'below', '-€2 000.00 / -20.0%'],
    'lower quartile' => [900000, 'Within the middle range, around the median', 'within', '-€1 000.00 / -10.0%'],
    'upper quartile' => [1100000, 'Within the middle range, around the median', 'within', '+€1 000.00 / +10.0%'],
    'above' => [1200000, "Above the market's middle range", 'above', '+€2 000.00 / +20.0%'],
]);

test('unavailable comparisons show an explanation without numeric position or a misleading summary', function (VehicleCondition $condition, string $message) {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published, 'condition' => $condition]);

    $this->get(route('listings.show', $listing->slug))
        ->assertSee('Compare with the market')->assertSee($message)
        ->assertDontSee('data-price-position=', false)->assertDontSee('Lower quartile')
        ->assertSee('Asking-price comparison, not a valuation.');
})->with([
    'insufficient sample' => [VehicleCondition::Used, 'Not enough comparable adverts yet.'],
    'damaged vehicle' => [VehicleCondition::Damaged, 'Estimates are unavailable for adverts marked damaged.'],
]);
