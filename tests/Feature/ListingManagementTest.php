<?php

use App\Enums\ListingStatus;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\ListingPriceChange;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    config(['media-library.image_driver' => 'gd', 'media-library.image_optimizers' => [], 'marketplace.image_analysis.python_binary' => null]);
});

/**
 * @return array<string, mixed>
 */
function listingFormInput(CarModel $carModel): array
{
    return [
        'make_id' => $carModel->make_id,
        'car_model_id' => $carModel->id,
        'production_year' => 2018,
        'mileage' => 150000,
        'price' => '12999.50',
        'fuel_type' => 'petrol',
        'transmission' => 'manual',
        'body_type' => 'hatchback',
        'condition' => 'used',
        'description' => 'A passenger car offered for sale.',
        'region' => 'vilnius',
        'contact_phone' => '+37060000000',
    ];
}

test('verified sellers can open the creation form and see only their own listings', function () {
    $listing = Listing::factory()->create();
    Listing::factory()->create();

    $this->actingAs($listing->seller)->get(route('listings.create'))->assertOk()->assertSee('Asking price');
    $this->get(route('listings.mine'))->assertOk()
        ->assertViewHas('listings', fn ($listings): bool => $listings->modelKeys() === [$listing->id]);
    $this->get(route('listings.edit', $listing->slug))->assertOk()->assertSee('Vehicle photos');
});

test('saving a draft assigns its owner and records the initial asking price', function () {
    $seller = User::factory()->create();

    $response = $this->actingAs($seller)->post(route('listings.store'), listingFormInput(CarModel::factory()->create()));

    $listing = Listing::firstOrFail();
    $response->assertRedirect(route('listings.edit', $listing->slug));
    expect($listing->status)->toBe(ListingStatus::Draft);
    expect($listing->seller_id)->toBe($seller->id);
    expect($listing->price_cents)->toBe(1299950);
    expect($listing->price_changed_at)->toBeNull();
    $this->assertDatabaseHas('listing_price_changes', ['listing_id' => $listing->id, 'price_cents' => 1299950]);
    $this->assertDatabaseCount('listing_price_changes', 1);
});

test('a changed asking price records a new history entry while the slug stays stable', function () {
    $seller = User::factory()->create();
    $input = listingFormInput(CarModel::factory()->create());
    $this->actingAs($seller)->post(route('listings.store'), $input);
    $listing = Listing::firstOrFail();
    $originalSlug = $listing->slug;
    $input['price'] = '12345,67';
    $input['production_year'] = 2019;

    $this->put(route('listings.update', $listing->slug), $input)->assertRedirect(route('listings.edit', $originalSlug));

    $listing->refresh();
    expect($listing->price_cents)->toBe(1234567);
    expect($listing->price_changed_at)->not->toBeNull();
    expect($listing->slug)->toBe($originalSlug);
    $this->assertDatabaseHas('listing_price_changes', ['listing_id' => $listing->id, 'price_cents' => 1234567]);
    $this->assertDatabaseCount('listing_price_changes', 2);
});

test('saving an unchanged asking price does not create duplicate history', function () {
    $seller = User::factory()->create();
    $input = listingFormInput(CarModel::factory()->create());
    $this->actingAs($seller)->post(route('listings.store'), $input);
    $listing = Listing::firstOrFail();
    $input['description'] = 'Updated vehicle description.';

    $this->put(route('listings.update', $listing->slug), $input)->assertRedirect();

    $this->assertDatabaseCount('listing_price_changes', 1);
    expect($listing->fresh()->price_changed_at)->toBeNull();
    expect($listing->fresh()->description)->toBe('Updated vehicle description.');
});

test('invalid euro amounts and forged ownership never create listings', function (array $replacement, string $error) {
    $input = array_replace(listingFormInput(CarModel::factory()->create()), $replacement);

    $this->actingAs(User::factory()->create())->post(route('listings.store'), $input)->assertSessionHasErrors($error);

    $this->assertDatabaseCount('listings', 0);
    $this->assertDatabaseCount('listing_price_changes', 0);
})->with([
    'fractional cent' => [['price' => '10.001'], 'price'],
    'negative euros' => [['price' => '-10'], 'price'],
    'zero euros' => [['price' => '0'], 'price_cents'],
    'forged seller' => [['seller_id' => 999999], 'seller_id'],
]);

test('guests and unverified sellers cannot open listing forms', function () {
    $this->get(route('listings.create'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->create())->get(route('listings.create'))
        ->assertRedirect(route('verification.notice'));
});

test('another seller cannot edit update or delete an advert', function () {
    $listing = Listing::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->get(route('listings.edit', $listing->slug))->assertForbidden();
    $this->put(route('listings.update', $listing->slug), listingFormInput($listing->carModel))->assertForbidden();
    $this->delete(route('listings.destroy', $listing->slug))->assertForbidden();

    $this->assertModelExists($listing);
});

test('draft creation rolls back if the initial history write fails', function () {
    $input = listingFormInput(CarModel::factory()->create());
    $seller = User::factory()->create();
    $event = 'eloquent.creating: '.ListingPriceChange::class;
    Event::listen($event, fn () => throw new RuntimeException('Simulated history failure.'));

    try {
        $this->actingAs($seller)->post(route('listings.store'), $input)->assertInternalServerError();
    } finally {
        Event::forget($event);
    }

    $this->assertDatabaseCount('listings', 0);
    $this->assertDatabaseCount('listing_price_changes', 0);
});

test('a price edit rolls back if its history write fails', function () {
    $listing = Listing::factory()->create(['price_cents' => 1299950]);
    $input = listingFormInput($listing->carModel);
    $input['price'] = '10000';
    $event = 'eloquent.creating: '.ListingPriceChange::class;
    Event::listen($event, fn () => throw new RuntimeException('Simulated history failure.'));

    try {
        $this->actingAs($listing->seller)->put(route('listings.update', $listing->slug), $input)->assertInternalServerError();
    } finally {
        Event::forget($event);
    }

    expect($listing->fresh()->price_cents)->toBe(1299950);
    expect($listing->fresh()->price_changed_at)->toBeNull();
    $this->assertDatabaseCount('listing_price_changes', 0);
});

test('owners can upload photos choose a cover and remove a photo', function () {
    $listing = Listing::factory()->create();
    $this->actingAs($listing->seller)->post(route('listings.photos.store', $listing->slug), [
        'photos' => [UploadedFile::fake()->image('first.jpg'), UploadedFile::fake()->image('second.jpg')],
    ])->assertRedirect(route('listings.edit', $listing->slug).'#vehicle-photos')
        ->assertSessionHas('status', 'Photos uploaded.');
    $photos = $listing->media()->ordered()->get();

    $this->put(route('listings.photos.cover', [$listing->slug, $photos[1]->id]))
        ->assertRedirect(route('listings.edit', $listing->slug).'#vehicle-photos')
        ->assertSessionHas('status', 'Cover photo updated.');
    expect($listing->coverPhoto()->id)->toBe($photos[1]->id);

    $path = $photos[1]->getPathRelativeToRoot();
    $this->delete(route('listings.photos.destroy', [$listing->slug, $photos[1]->id]))
        ->assertRedirect(route('listings.edit', $listing->slug).'#vehicle-photos')
        ->assertSessionHas('status', 'Photo removed.');

    Storage::disk('public')->assertMissing($path);
    expect($listing->coverPhoto()->id)->toBe($photos[0]->id);
    $this->get(route('listings.edit', $listing->slug))->assertOk()
        ->assertSee('href="#vehicle-photos"', false)
        ->assertSee('id="vehicle-photos"', false)
        ->assertSee('id="vehicle-photos-heading"', false);
});

test('a mixed invalid photo batch is rejected before any files are stored', function () {
    $listing = Listing::factory()->create();

    $this->actingAs($listing->seller)->post(route('listings.photos.store', $listing->slug), [
        'photos' => [UploadedFile::fake()->image('car.jpg'), UploadedFile::fake()->create('document.pdf', 1, 'application/pdf')],
    ])->assertSessionHasErrors('photos.1');

    $this->assertDatabaseCount('media', 0);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('photo operations reject other sellers and photos from a different listing', function () {
    $listing = Listing::factory()->create();
    $otherListing = Listing::factory()->for($listing->seller, 'seller')->create();
    $otherPhoto = $otherListing->addPhoto(UploadedFile::fake()->image('other.jpg'));

    $this->actingAs(User::factory()->create())->post(route('listings.photos.store', $listing->slug), [
        'photos' => [UploadedFile::fake()->image('car.jpg')],
    ])->assertForbidden();

    $this->actingAs($listing->seller);
    $this->delete(route('listings.photos.destroy', [$listing->slug, $otherPhoto->id]))->assertNotFound();
    $this->put(route('listings.photos.cover', [$listing->slug, $otherPhoto->id]))->assertNotFound();

    $this->assertModelExists($otherPhoto);
    Storage::disk('public')->assertExists($otherPhoto->getPathRelativeToRoot());
});

test('owner deletion cleans up photos favorites and price history', function () {
    $listing = Listing::factory()->create();
    $photo = $listing->addPhoto(UploadedFile::fake()->image('car.jpg'));
    ListingPriceChange::factory()->for($listing)->create();
    User::factory()->create()->favoriteListings()->attach($listing);
    $path = $photo->getPathRelativeToRoot();

    $this->actingAs($listing->seller)->delete(route('listings.destroy', $listing->slug))->assertRedirect(route('listings.mine'));

    $this->assertModelMissing($listing);
    $this->assertDatabaseCount('media', 0);
    $this->assertDatabaseCount('favorites', 0);
    $this->assertDatabaseCount('listing_price_changes', 0);
    Storage::disk('public')->assertMissing($path);
});

test('vehicle descriptions are escaped when the edit form is rendered', function () {
    $listing = Listing::factory()->create(['description' => '<script>alert("unsafe")</script>']);

    $this->actingAs($listing->seller)->get(route('listings.edit', $listing->slug))
        ->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert("unsafe")</script>', false);
});

test('the creation form still renders after malformed array input is rejected', function () {
    CarModel::factory()->create();

    $this->actingAs(User::factory()->create())->withSession([
        '_old_input' => ['make_id' => ['invalid'], 'price' => ['invalid'], 'description' => ['invalid']],
    ])->get(route('listings.create'))->assertOk();
});

test('engine capacity in litres is stored as exact cubic centimetres', function (string $litres, int $expectedCc) {
    $input = listingFormInput(CarModel::factory()->create());
    $input['engine_capacity_litres'] = $litres;

    $this->actingAs(User::factory()->create())->post(route('listings.store'), $input)
        ->assertSessionHasNoErrors()->assertRedirect();

    $this->assertDatabaseHas('listings', ['engine_capacity_cc' => $expectedCc]);
})->with([
    ['1.6', 1600], ['1,6', 1600], ['1.598', 1598], ['2', 2000], ['0.999', 999],
]);

test('invalid litre values are rejected', function (string $litres, string $error) {
    $input = listingFormInput(CarModel::factory()->create());
    $input['engine_capacity_litres'] = $litres;

    $this->actingAs(User::factory()->create())->post(route('listings.store'), $input)->assertSessionHasErrors($error);

    $this->assertDatabaseCount('listings', 0);
})->with([
    ['1.1234', 'engine_capacity_litres'],
    ['-1.6', 'engine_capacity_litres'],
    ['1600', 'engine_capacity_litres'],
    ['0', 'engine_capacity_cc'],
]);

test('the edit form displays capacity in litres without losing precision', function () {
    $listing = Listing::factory()->create(['engine_capacity_cc' => 1598]);

    $this->actingAs($listing->seller)->get(route('listings.edit', $listing->slug))
        ->assertOk()->assertSee('value="1.598"', false);
});

test('clearing the capacity field removes an existing capacity', function () {
    $listing = Listing::factory()->create(['engine_capacity_cc' => 1600]);
    $input = listingFormInput($listing->carModel);
    $input['engine_capacity_litres'] = '';

    $this->actingAs($listing->seller)->put(route('listings.update', $listing->slug), $input)
        ->assertSessionHasNoErrors()->assertRedirect();

    expect($listing->fresh()->engine_capacity_cc)->toBeNull();
});

test('changing to electric clears a previous combustion engine capacity', function () {
    $listing = Listing::factory()->create(['engine_capacity_cc' => 1600]);
    $input = listingFormInput($listing->carModel);
    $input['fuel_type'] = 'electric';

    $this->actingAs($listing->seller)->put(route('listings.update', $listing->slug), $input)
        ->assertSessionHasNoErrors()->assertRedirect();

    expect($listing->fresh()->engine_capacity_cc)->toBeNull();
});

test('electric adverts cannot submit a capacity in litres', function () {
    $input = listingFormInput(CarModel::factory()->create());
    $input['fuel_type'] = 'electric';
    $input['engine_capacity_litres'] = '1.6';

    $this->actingAs(User::factory()->create())->post(route('listings.store'), $input)
        ->assertSessionHasErrors('engine_capacity_litres');

    $this->assertDatabaseCount('listings', 0);
});
