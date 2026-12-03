<?php

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;

test('public and authentication pages share the marketplace shell', function (string $routeName) {
    $this->get(route($routeName))->assertOk()
        ->assertSee('Car Marketplace')->assertSee('Sell your car')
        ->assertSee('id="mobile-navigation"', false)->assertSee('Skip to content')
        ->assertSee('Asking-price comparisons are not valuations.')
        ->assertSee('data-favourite-count="0"', false)
        ->assertDontSee('fonts.bunny.net')->assertDontSee('Administration');
})->with(['listings.index', 'login', 'register', 'password.request']);

test('header favourites count belongs only to the signed in user and retains unavailable bookmarks', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $published = Listing::factory()->create(['status' => ListingStatus::Published]);
    $unavailable = Listing::factory()->create(['status' => ListingStatus::Withdrawn]);
    $user->favoriteListings()->attach([$published->id, $unavailable->id]);
    $other->favoriteListings()->attach($published);

    $this->actingAs($user)->get(route('listings.index'))->assertOk()
        ->assertSee('data-favourite-count="2"', false)->assertSee('My favourites, 2 saved adverts');
    $this->actingAs($other)->get(route('listings.index'))->assertOk()
        ->assertSee('data-favourite-count="1"', false);
    $this->assertDatabaseCount('favorites', 3);
});

test('the account menu preserves administrator access boundaries', function () {
    $seller = User::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($seller)->get(route('listings.index'))->assertOk()
        ->assertSee('My listings')->assertSee(route('profile.edit'))->assertDontSee('Administration');
    $this->actingAs($admin)->get(route('listings.index'))->assertOk()
        ->assertSee('Administration')->assertSee(route('admin.listings.index'));
});
