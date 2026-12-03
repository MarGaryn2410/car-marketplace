<?php

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\Make;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    config(['media-library.image_driver' => 'gd', 'media-library.image_optimizers' => []]);
});

test('owners can publish withdraw and republish while preserving first publication time', function () {
    $this->freezeTime();
    $listing = Listing::factory()->create();
    $listing->addPhoto(UploadedFile::fake()->image('car.jpg'));

    $this->actingAs($listing->seller)->post(route('listings.publish', $listing->slug))
        ->assertRedirect(route('listings.show', $listing->slug));
    $listing->refresh();
    $firstPublication = $listing->published_at->toDateTimeString();
    expect($listing->status)->toBe(ListingStatus::Published);
    $this->assertDatabaseCount('listing_price_changes', 0);

    $this->delete(route('listings.withdraw', $listing->slug))->assertRedirect(route('listings.edit', $listing->slug));
    expect($listing->fresh()->status)->toBe(ListingStatus::Withdrawn);
    $this->travel(1)->day();
    $this->post(route('listings.publish', $listing->slug))->assertRedirect();

    expect($listing->fresh()->published_at->toDateTimeString())->toBe($firstPublication);
    expect($listing->fresh()->status)->toBe(ListingStatus::Published);
    $this->travelBack();
});

test('publication requires at least one photo', function () {
    $listing = Listing::factory()->create();

    $this->actingAs($listing->seller)->post(route('listings.publish', $listing->slug))
        ->assertSessionHasErrors(['publication' => 'Add at least one vehicle photo before publishing.']);

    expect($listing->fresh()->status)->toBe(ListingStatus::Draft);
    expect($listing->fresh()->published_at)->toBeNull();
});

test('publication rejects inactive or mismatched vehicle references', function (string $problem) {
    $listing = Listing::factory()->create();

    match ($problem) {
        'make' => $listing->make->update(['is_active' => false]),
        'model' => $listing->carModel->update(['is_active' => false]),
        'mismatch' => $listing->update(['make_id' => Make::factory()->create()->id]),
    };

    $this->actingAs($listing->seller)->post(route('listings.publish', $listing->slug))
        ->assertSessionHasErrors(['publication' => 'Choose an active make and matching model before publishing.']);

    expect($listing->fresh()->status)->toBe(ListingStatus::Draft);
})->with(['make', 'model', 'mismatch']);

test('another seller cannot publish or withdraw an advert', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => now()]);

    $this->actingAs(User::factory()->create())->post(route('listings.publish', $listing->slug))->assertForbidden();
    $this->delete(route('listings.withdraw', $listing->slug))->assertForbidden();

    expect($listing->fresh()->status)->toBe(ListingStatus::Published);
});

test('hidden sold and already published adverts cannot be published by their owner', function (ListingStatus $status) {
    $listing = Listing::factory()->create(['status' => $status]);

    $this->actingAs($listing->seller)->post(route('listings.publish', $listing->slug))->assertForbidden();

    expect($listing->fresh()->status)->toBe($status);
})->with([ListingStatus::Hidden, ListingStatus::Sold, ListingStatus::Published]);

test('withdrawal is restricted to published adverts', function (ListingStatus $status) {
    $listing = Listing::factory()->create(['status' => $status]);

    $this->actingAs($listing->seller)->delete(route('listings.withdraw', $listing->slug))->assertForbidden();
})->with([ListingStatus::Draft, ListingStatus::Hidden, ListingStatus::Sold, ListingStatus::Withdrawn]);

test('guests and unverified owners cannot publish', function () {
    $listing = Listing::factory()->for(User::factory()->unverified(), 'seller')->create();

    $this->post(route('listings.publish', $listing->slug))->assertRedirect(route('login'));
    $this->actingAs($listing->seller)->post(route('listings.publish', $listing->slug))
        ->assertRedirect(route('verification.notice'));
});

test('the last published photo must be retained until the advert is withdrawn', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => now()]);
    $photo = $listing->addPhoto(UploadedFile::fake()->image('car.jpg'));
    $path = $photo->getPathRelativeToRoot();

    $this->actingAs($listing->seller)->delete(route('listings.photos.destroy', [$listing->slug, $photo->id]))
        ->assertSessionHasErrors('photos');
    Storage::disk('public')->assertExists($path);
    $this->assertModelExists($photo);

    $this->delete(route('listings.withdraw', $listing->slug));
    $this->delete(route('listings.photos.destroy', [$listing->slug, $photo->id]))->assertRedirect();
    Storage::disk('public')->assertMissing($path);
});
