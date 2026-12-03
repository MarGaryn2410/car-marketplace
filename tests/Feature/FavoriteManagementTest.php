<?php

use App\Enums\ListingStatus;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\User;

test('guests must sign in to manage favourites', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => now()]);

    $this->get(route('favorites.index'))->assertRedirect(route('login'));
    $this->post(route('favorites.store', $listing->slug))->assertRedirect(route('login'));
    $this->delete(route('favorites.destroy', $listing->slug))->assertRedirect(route('login'));

    $this->assertDatabaseCount('favorites', 0);
});

test('registered users can save an advert once and see its saved state', function () {
    $user = User::factory()->unverified()->create();
    $listing = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => now()]);

    $this->actingAs($user)->from(route('listings.show', $listing->slug))
        ->post(route('favorites.store', $listing->slug))->assertRedirect(route('listings.show', $listing->slug));
    $this->post(route('favorites.store', $listing->slug))->assertRedirect();

    $this->assertDatabaseCount('favorites', 1);
    $this->assertDatabaseHas('favorites', ['user_id' => $user->id, 'listing_id' => $listing->id]);
    $this->get(route('listings.show', $listing->slug))->assertOk()
        ->assertViewHas('isFavorite', true)->assertSee('Remove favourite');
    $this->get(route('listings.index'))->assertOk()
        ->assertViewHas('favoriteIds', [$listing->id])->assertSee('Remove favourite');
    $this->get(route('favorites.index'))->assertOk()->assertSee('My favourites');
});

test('submitted user identifiers cannot save an advert for another account', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $listing = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => now()]);

    $this->actingAs($user)->post(route('favorites.store', $listing->slug), ['user_id' => $otherUser->id])->assertRedirect();

    $this->assertDatabaseHas('favorites', ['user_id' => $user->id, 'listing_id' => $listing->id]);
    $this->assertDatabaseMissing('favorites', ['user_id' => $otherUser->id, 'listing_id' => $listing->id]);
});

test('only published adverts can be added to favourites', function (ListingStatus $status) {
    $listing = Listing::factory()->create(['status' => $status]);

    $this->actingAs(User::factory()->create())->post(route('favorites.store', $listing->slug))->assertNotFound();

    $this->assertDatabaseCount('favorites', 0);
})->with([ListingStatus::Draft, ListingStatus::Hidden, ListingStatus::Withdrawn, ListingStatus::Sold]);

test('removing a favourite affects only the current user and can be repeated', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $listing = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => now()]);
    $user->favoriteListings()->attach($listing);
    $otherUser->favoriteListings()->attach($listing);

    $this->actingAs($user)->from(route('favorites.index'))->delete(route('favorites.destroy', $listing->slug))
        ->assertRedirect(route('favorites.index'));
    $this->delete(route('favorites.destroy', $listing->slug))->assertRedirect();

    $this->assertDatabaseMissing('favorites', ['user_id' => $user->id, 'listing_id' => $listing->id]);
    $this->assertDatabaseHas('favorites', ['user_id' => $otherUser->id, 'listing_id' => $listing->id]);
    $this->assertModelExists($listing);
});

test('the favourites page contains only the current users saved public adverts', function () {
    $user = User::factory()->create();
    $saved = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => now()]);
    $other = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => now()]);
    $privateModel = CarModel::factory()->create(['name' => 'Confidential Model']);
    $hidden = Listing::factory()->for($privateModel)->create(['status' => ListingStatus::Hidden]);
    $user->favoriteListings()->attach([$saved->id, $hidden->id]);
    User::factory()->create()->favoriteListings()->attach($other);

    $this->actingAs($user)->get(route('favorites.index'))->assertOk()
        ->assertViewHas('listings', fn ($listings): bool => $listings->modelKeys() === [$saved->id])
        ->assertViewHas('unavailableCount', 1)
        ->assertDontSee('Confidential Model')
        ->assertDontSee($hidden->slug);
});

test('saved adverts disappear on withdrawal and reappear on republication', function () {
    $user = User::factory()->create();
    $listing = Listing::factory()->create(['status' => ListingStatus::Withdrawn]);
    $user->favoriteListings()->attach($listing);

    $this->actingAs($user)->get(route('favorites.index'))->assertOk()
        ->assertViewHas('listings', fn ($listings): bool => $listings->isEmpty());
    $this->assertDatabaseCount('favorites', 1);

    $listing->status = ListingStatus::Published;
    $listing->published_at = now();
    $listing->save();

    $this->get(route('favorites.index'))->assertOk()
        ->assertViewHas('listings', fn ($listings): bool => $listings->modelKeys() === [$listing->id]);
});

test('users can remove a previously saved unavailable advert', function () {
    $user = User::factory()->create();
    $listing = Listing::factory()->create(['status' => ListingStatus::Hidden]);
    $user->favoriteListings()->attach($listing);

    $this->actingAs($user)->delete(route('favorites.destroy', $listing->slug))->assertRedirect();

    $this->assertDatabaseCount('favorites', 0);
});

test('guest public pages offer sign in while private previews offer no save action', function () {
    $published = Listing::factory()->create(['status' => ListingStatus::Published, 'published_at' => now()]);
    $draft = Listing::factory()->create();

    $this->get(route('listings.show', $published->slug))->assertOk()->assertSee('Sign in to save this advert');
    $this->actingAs($draft->seller)->get(route('listings.show', $draft->slug))->assertOk()->assertDontSee('Save favourite');
});
