<?php

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('only verified administrators see moderation actions on the advert page', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);
    $action = 'action="'.route('admin.listings.hide', $listing->slug).'"';

    $this->get(route('listings.show', $listing->slug))->assertDontSee($action, false);
    $this->actingAs($listing->seller)->get(route('listings.show', $listing->slug))->assertDontSee($action, false);
    $this->actingAs(User::factory()->unverified()->create(['is_admin' => true]))
        ->get(route('listings.show', $listing->slug))->assertDontSee($action, false);
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('listings.show', $listing->slug))
        ->assertSee($action, false)->assertSee('name="return_to" value="advert"', false);
});

test('moderation from the advert page returns to its preview and release does not republish', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    $this->post(route('admin.listings.hide', $listing->slug), ['return_to' => 'advert'])
        ->assertRedirect(route('listings.show', $listing->slug));
    expect($listing->fresh()->status)->toBe(ListingStatus::Hidden);
    $this->get(route('listings.show', $listing->slug))->assertSee('Release to owner')->assertSee('Advert hidden from public browsing.');
    $this->delete(route('admin.listings.unhide', $listing->slug), ['return_to' => 'advert'])
        ->assertRedirect(route('listings.show', $listing->slug));

    expect($listing->fresh()->status)->toBe(ListingStatus::Withdrawn);
});

test('photo review offers actions for both adverts and retains review pagination after hiding', function () {
    Storage::fake('public');
    config([
        'media-library.image_driver' => 'gd', 'media-library.image_optimizers' => [],
        'marketplace.image_analysis.phash_threshold' => 0,
    ]);
    $first = Listing::factory()->create(['status' => ListingStatus::Published]);
    $second = Listing::factory()->for($first->carModel)->create(['status' => ListingStatus::Published]);
    foreach ([$first, $second] as $listing) {
        $photo = $listing->addPhoto(UploadedFile::fake()->image('car.jpg'));
        $photo->phash = '0000000000000000';
        $photo->save();
    }
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    $this->get(route('admin.duplicates.index'))
        ->assertSee('aria-label="Hide advert #'.$first->id.'"', false)
        ->assertSee('aria-label="Hide advert #'.$second->id.'"', false)
        ->assertSee('name="return_to" value="photo-review"', false);
    $this->post(route('admin.listings.hide', $first->slug), ['return_to' => 'photo-review', 'page' => 2, 'similar_page' => 3])
        ->assertRedirect(route('admin.duplicates.index', ['page' => 2, 'similar_page' => 3]).'#visually-similar-photos');
    $this->get(route('admin.duplicates.index'))
        ->assertSee('aria-label="Release advert #'.$first->id.' to owner"', false)
        ->assertSee('aria-label="Hide advert #'.$second->id.'"', false);
    $this->delete(route('admin.listings.unhide', $first->slug), ['return_to' => 'photo-review'])
        ->assertRedirect(route('admin.duplicates.index').'#visually-similar-photos');

    expect($first->fresh()->status)->toBe(ListingStatus::Withdrawn);
    expect($second->fresh()->status)->toBe(ListingStatus::Published);
});

test('untrusted moderation return destinations cannot redirect outside the allowlisted pages', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->post(route('admin.listings.hide', $listing->slug), ['return_to' => 'https://example.com'])
        ->assertRedirect(route('admin.listings.index'));
});
