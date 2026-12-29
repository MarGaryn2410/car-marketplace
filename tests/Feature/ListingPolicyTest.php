<?php

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;
use App\Policies\ListingPolicy;
use Illuminate\Support\Facades\Gate;

test('Laravel discovers the listing policy', function () {
    expect(Gate::getPolicyFor(Listing::class))->toBeInstanceOf(ListingPolicy::class);
});

test('listing access follows seller verification and administrator responsibilities', function (string $role, array $allowed) {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);
    $user = match ($role) {
        'owner' => $listing->seller,
        'unverified owner' => tap($listing->seller, fn (User $seller) => $seller->forceFill(['email_verified_at' => null])->save()),
        'other seller' => User::factory()->create(),
        'administrator' => User::factory()->create(['is_admin' => true]),
        'unverified administrator' => User::factory()->unverified()->create(['is_admin' => true]),
        'guest' => null,
    };

    foreach (['view', 'create', 'update', 'delete', 'favorite', 'withdraw', 'markAsSold', 'hide', 'unhide'] as $ability) {
        $arguments = $ability === 'create' ? Listing::class : $listing;
        expect(Gate::forUser($user)->allows($ability, $arguments))->toBe(in_array($ability, $allowed, true));
    }
})->with([
    'owner' => ['owner', ['view', 'create', 'update', 'delete', 'favorite', 'withdraw', 'markAsSold']],
    'unverified owner' => ['unverified owner', ['view', 'delete', 'favorite']],
    'other seller' => ['other seller', ['view', 'create', 'favorite']],
    'administrator' => ['administrator', ['view', 'create', 'hide', 'favorite']],
    'unverified administrator' => ['unverified administrator', ['view', 'favorite']],
    'guest' => ['guest', ['view']],
]);

test('unpublished listings are private to their owner and verified administrators', function (ListingStatus $status) {
    $listing = Listing::factory()->create(['status' => $status]);
    $otherUser = User::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    expect(Gate::forUser(null)->allows('view', $listing))->toBeFalse();
    expect($otherUser->can('view', $listing))->toBeFalse();
    expect($listing->seller->can('view', $listing))->toBeTrue();
    expect($admin->can('view', $listing))->toBeTrue();
    expect(User::factory()->unverified()->create(['is_admin' => true])->can('view', $listing))->toBeFalse();
})->with([ListingStatus::Draft, ListingStatus::Hidden, ListingStatus::Withdrawn, ListingStatus::Sold]);

test('owners may publish only drafts and withdrawn listings', function (ListingStatus $status, bool $allowed) {
    $listing = Listing::factory()->create(['status' => $status]);

    expect($listing->seller->can('publish', $listing))->toBe($allowed);
    expect(User::factory()->create()->can('publish', $listing))->toBeFalse();
})->with([
    [ListingStatus::Draft, true],
    [ListingStatus::Withdrawn, true],
    [ListingStatus::Published, false],
    [ListingStatus::Hidden, false],
    [ListingStatus::Sold, false],
]);

test('only verified administrators may unhide a hidden listing', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Hidden]);
    $admin = User::factory()->create(['is_admin' => true]);

    expect($admin->can('unhide', $listing))->toBeTrue();
    expect($listing->seller->can('unhide', $listing))->toBeFalse();
    expect(User::factory()->unverified()->create(['is_admin' => true])->can('unhide', $listing))->toBeFalse();
    expect($admin->can('hide', $listing))->toBeFalse();
});

test('unverified owners cannot publish their drafts', function () {
    $seller = User::factory()->unverified()->create();
    $listing = Listing::factory()->for($seller, 'seller')->create();

    expect($seller->can('publish', $listing))->toBeFalse();
});
