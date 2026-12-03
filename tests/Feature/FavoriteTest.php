<?php

use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

test('users can save listings and retrieve favorites from either relationship', function () {
    $user = User::factory()->create();
    $listing = Listing::factory()->create();

    $user->favoriteListings()->attach($listing);

    $this->assertDatabaseHas('favorites', ['user_id' => $user->id, 'listing_id' => $listing->id]);
    expect($user->favoriteListings->modelKeys())->toBe([$listing->id]);
    expect($listing->favoritedBy->modelKeys())->toBe([$user->id]);
    expect($user->favoriteListings->first()->pivot->created_at)->not->toBeNull();
    expect($user->favoriteListings->first()->pivot->updated_at)->not->toBeNull();
});

test('repeatedly saving the same favorite can be idempotent', function () {
    $user = User::factory()->create();
    $listing = Listing::factory()->create();

    $user->favoriteListings()->syncWithoutDetaching([$listing->id]);
    $user->favoriteListings()->syncWithoutDetaching([$listing->id]);

    $this->assertDatabaseCount('favorites', 1);
});

test('the database rejects duplicate user and listing pairs', function () {
    $user = User::factory()->create();
    $listing = Listing::factory()->create();
    $user->favoriteListings()->attach($listing);

    expect(fn () => $user->favoriteListings()->attach($listing))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('removing a favorite leaves other users favorites and the listing intact', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $listing = Listing::factory()->create();
    $user->favoriteListings()->attach($listing);
    $otherUser->favoriteListings()->attach($listing);

    $user->favoriteListings()->detach($listing);

    $this->assertDatabaseMissing('favorites', ['user_id' => $user->id, 'listing_id' => $listing->id]);
    $this->assertDatabaseHas('favorites', ['user_id' => $otherUser->id, 'listing_id' => $listing->id]);
    $this->assertModelExists($listing);
});

test('deleting a listing removes its favorites and preserves the users', function () {
    $user = User::factory()->create();
    $listing = Listing::factory()->create();
    $user->favoriteListings()->attach($listing);

    $listing->delete();

    $this->assertDatabaseCount('favorites', 0);
    $this->assertModelExists($user);
});

test('deleting a user removes their favorites and preserves other sellers listings', function () {
    $user = User::factory()->create();
    $listing = Listing::factory()->create();
    $user->favoriteListings()->attach($listing);

    $user->delete();

    $this->assertDatabaseCount('favorites', 0);
    $this->assertModelExists($listing);
});

test('favorites cannot reference a missing user', function () {
    $user = User::factory()->create();
    $listing = Listing::factory()->create();
    $user->delete();

    expect(fn () => DB::table('favorites')->insert(['user_id' => $user->id, 'listing_id' => $listing->id]))
        ->toThrow(QueryException::class);
});

test('favorites cannot reference a missing listing', function () {
    $user = User::factory()->create();
    $listing = Listing::factory()->create();
    $listing->delete();

    expect(fn () => DB::table('favorites')->insert(['user_id' => $user->id, 'listing_id' => $listing->id]))
        ->toThrow(QueryException::class);
});
