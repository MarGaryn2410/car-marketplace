<?php

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;

test('administrator assignment requires an existing verified account and is repeatable', function () {
    $user = User::factory()->create();

    $this->artisan('marketplace:make-admin', ['email' => $user->email])->assertSuccessful();
    $this->artisan('marketplace:make-admin', ['email' => $user->email])->assertSuccessful();

    expect($user->fresh()->is_admin)->toBeTrue();
    $this->assertDatabaseCount('users', 1);
});

test('administrator assignment rejects missing and unverified accounts', function () {
    $user = User::factory()->unverified()->create();

    $this->artisan('marketplace:make-admin', ['email' => 'missing@example.com'])->assertFailed();
    $this->artisan('marketplace:make-admin', ['email' => $user->email])->assertFailed();

    expect($user->fresh()->is_admin)->toBeFalse();
    $this->assertDatabaseCount('users', 1);
});

test('admin routes require authentication', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);

    $this->get(route('admin.listings.index'))->assertRedirect(route('login'));
    $this->post(route('admin.listings.hide', $listing->slug))->assertRedirect(route('login'));
    $this->delete(route('admin.listings.unhide', $listing->slug))->assertRedirect(route('login'));

    expect($listing->fresh()->status)->toBe(ListingStatus::Published);
});

test('ordinary sellers cannot access admin routes even for their own advert', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);

    $this->actingAs($listing->seller)->get(route('admin.listings.index'))->assertForbidden();
    $this->post(route('admin.listings.hide', $listing->slug))->assertForbidden();
    $this->delete(route('admin.listings.unhide', $listing->slug))->assertForbidden();

    expect($listing->fresh()->status)->toBe(ListingStatus::Published);
});

test('unverified administrators must verify their email before moderation', function () {
    $admin = User::factory()->unverified()->create(['is_admin' => true]);
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);

    $this->actingAs($admin)->get(route('admin.listings.index'))->assertRedirect(route('verification.notice'));
    $this->post(route('admin.listings.hide', $listing->slug))->assertRedirect(route('verification.notice'));
    $this->delete(route('admin.listings.unhide', $listing->slug))->assertRedirect(route('verification.notice'));

    expect($listing->fresh()->status)->toBe(ListingStatus::Published);
});

test('administrators can review all advert statuses with pagination', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    foreach (ListingStatus::cases() as $status) {
        Listing::factory()->create(['status' => $status]);
    }

    $this->actingAs($admin)->get(route('admin.listings.index'))->assertOk()
        ->assertSee('Administration')
        ->assertViewHas('listings', fn ($listings): bool => $listings->total() === 5 && $listings->perPage() === 20);
});

test('administrators hide adverts and release them without automatic republication', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $publishedAt = now()->subDay()->startOfSecond();
    $listing = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => $publishedAt]);
    $listing->priceChanges()->create(['price_cents' => $listing->price_cents, 'recorded_at' => $publishedAt]);

    $this->actingAs($admin)->post(route('admin.listings.hide', $listing->slug))
        ->assertRedirect(route('admin.listings.index'));
    expect($listing->fresh()->status)->toBe(ListingStatus::Hidden);

    $this->actingAs($listing->seller)->post(route('listings.publish', $listing->slug))->assertForbidden();
    $this->actingAs($admin)->delete(route('admin.listings.unhide', $listing->slug))
        ->assertRedirect(route('admin.listings.index'));

    expect($listing->fresh()->status)->toBe(ListingStatus::Withdrawn);
    expect($listing->fresh()->published_at->equalTo($publishedAt))->toBeTrue();
    $this->assertDatabaseCount('listing_price_changes', 1);

    $this->get(route('listings.edit', $listing->slug))->assertForbidden();
    $this->delete(route('listings.destroy', $listing->slug))->assertForbidden();
    $this->assertModelExists($listing);
});

test('moderation rejects invalid status transitions', function (ListingStatus $status) {
    $admin = User::factory()->create(['is_admin' => true]);
    $listing = Listing::factory()->create(['status' => $status]);

    $this->actingAs($admin);
    if ($status !== ListingStatus::Published) {
        $this->post(route('admin.listings.hide', $listing->slug))->assertForbidden();
    }
    if ($status !== ListingStatus::Hidden) {
        $this->delete(route('admin.listings.unhide', $listing->slug))->assertForbidden();
    }

    expect($listing->fresh()->status)->toBe($status);
})->with(ListingStatus::cases());
