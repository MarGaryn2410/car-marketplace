<?php

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;

test('seller profiles show only that sellers published adverts even to owners and admins', function () {
    $seller = User::factory()->create(['bio' => 'Passenger cars in Lithuania.']);
    $published = Listing::factory()->for($seller, 'seller')->create(['status' => ListingStatus::Published]);
    foreach ([ListingStatus::Draft, ListingStatus::Withdrawn, ListingStatus::Hidden, ListingStatus::Sold] as $status) {
        Listing::factory()->for($seller, 'seller')->create(['status' => $status]);
    }
    Listing::factory()->create(['status' => ListingStatus::Published]);

    $this->get(route('profile.show', $seller->username))->assertOk()
        ->assertSee($seller->name)->assertSee($seller->bio)->assertDontSee($seller->email)
        ->assertSee('Email address confirmed')->assertDontSee('followers')
        ->assertViewHas('listings', fn ($listings): bool => $listings->getCollection()->modelKeys() === [$published->id]);
    $this->actingAs($seller)->get(route('profile.show', $seller->username))
        ->assertViewHas('listings', fn ($listings): bool => $listings->total() === 1);
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('profile.show', $seller->username))
        ->assertViewHas('listings', fn ($listings): bool => $listings->total() === 1);
});

test('seller profiles paginate adverts with a stable newest first order', function () {
    $seller = User::factory()->create();
    $adverts = Listing::factory()->for($seller, 'seller')->count(13)
        ->create(['status' => ListingStatus::Published, 'published_at' => now()->startOfSecond()]);

    $this->get(route('profile.show', $seller->username))->assertOk()
        ->assertViewHas('listings', fn ($listings): bool => $listings->total() === 13
            && $listings->count() === 12 && $listings->first()->id === $adverts->last()->id);
    $this->get(route('profile.show', ['user' => $seller->username, 'page' => 2]))->assertOk()
        ->assertViewHas('listings', fn ($listings): bool => $listings->count() === 1
            && $listings->first()->id === $adverts->first()->id);
});

test('seller profiles escape content and show an empty state without false verification claims', function () {
    $seller = User::factory()->unverified()->create(['name' => '<b>Seller</b>', 'bio' => '<script>alert(1)</script>']);

    $this->get(route('profile.show', $seller->username))->assertOk()
        ->assertSee($seller->name)->assertDontSee($seller->name, false)
        ->assertSee($seller->bio)->assertDontSee($seller->bio, false)
        ->assertSee('This seller has no published vehicle adverts.')
        ->assertDontSee('Email address confirmed')->assertDontSee($seller->email);
});

test('seller profile favourite states belong to the current viewer', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);
    $viewer = User::factory()->create();
    $viewer->favoriteListings()->attach($listing);
    $url = route('profile.show', $listing->seller->username);

    $this->get($url)->assertViewHas('favoriteIds', []);
    $this->actingAs($viewer)->get($url)->assertViewHas('favoriteIds', [$listing->id]);
    $this->actingAs(User::factory()->create())->get($url)->assertViewHas('favoriteIds', []);
});

test('advert details link to the sellers profile', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);

    $this->get(route('listings.show', $listing->slug))->assertOk()
        ->assertSee(route('profile.show', $listing->seller->username));
});

test('unknown seller profiles return not found', function () {
    $this->get(route('profile.show', 'missing-seller'))->assertNotFound();
});
