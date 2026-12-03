<?php

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('owners can mark published adverts sold while retaining their records and photos', function () {
    Storage::fake('public');
    config(['media-library.image_driver' => 'gd', 'media-library.image_optimizers' => []]);
    $publishedAt = now()->subDay()->startOfSecond();
    $listing = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => $publishedAt]);
    $photo = $listing->addPhoto(UploadedFile::fake()->image('car.jpg'));
    $path = $photo->getPathRelativeToRoot();
    $history = $listing->priceChanges()->create(['price_cents' => $listing->price_cents, 'recorded_at' => $publishedAt]);
    $viewer = User::factory()->create();
    $viewer->favoriteListings()->attach($listing);
    $originalPrice = $listing->price_cents;

    $this->actingAs($listing->seller)->get(route('listings.edit', $listing->slug))->assertSee('Mark as sold');
    $this->post(route('listings.sold', $listing->slug))
        ->assertRedirect(route('listings.edit', $listing->slug))
        ->assertSessionHas('status', 'Advert marked as sold and removed from public browsing.');

    expect($listing->fresh()->status)->toBe(ListingStatus::Sold);
    expect($listing->fresh()->published_at->equalTo($publishedAt))->toBeTrue();
    expect($listing->fresh()->price_cents)->toBe($originalPrice);
    $this->assertModelExists($history);
    $this->assertDatabaseCount('listing_price_changes', 1);
    $this->assertModelExists($photo);
    Storage::disk('public')->assertExists($path);
    $this->assertDatabaseHas('favorites', ['user_id' => $viewer->id, 'listing_id' => $listing->id]);
    $this->get(route('listings.edit', $listing->slug))->assertSee('You marked this vehicle as sold.')
        ->assertDontSee('Mark as sold')->assertDontSee('Publish advert');
    $this->post(route('listings.publish', $listing->slug))->assertForbidden();

    $this->actingAs($viewer)->get(route('listings.show', $listing->slug))->assertNotFound();
    $this->get(route('listings.index'))->assertViewHas('listings', fn ($listings): bool => $listings->total() === 0);
    $this->get(route('favorites.index'))->assertViewHas('unavailableCount', 1)
        ->assertViewHas('listings', fn ($listings): bool => $listings->total() === 0);
});

test('sold action requires authentication and verified ownership', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);

    $this->post(route('listings.sold', $listing->slug))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->post(route('listings.sold', $listing->slug))->assertForbidden();
    $this->actingAs(User::factory()->create(['is_admin' => true]))->post(route('listings.sold', $listing->slug))->assertForbidden();
    $listing->seller->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($listing->seller)->post(route('listings.sold', $listing->slug))->assertRedirect(route('verification.notice'));

    expect($listing->fresh()->status)->toBe(ListingStatus::Published);
});

test('only published adverts can be marked sold', function (ListingStatus $status) {
    $listing = Listing::factory()->create(['status' => $status]);

    $this->actingAs($listing->seller)->post(route('listings.sold', $listing->slug))->assertForbidden();

    expect($listing->fresh()->status)->toBe($status);
})->with([ListingStatus::Draft, ListingStatus::Withdrawn, ListingStatus::Hidden, ListingStatus::Sold]);
