<?php

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('administrators cannot manage even their own listings through seller routes', function (bool $verified) {
    Storage::fake('public');
    config(['media-library.image_driver' => 'gd', 'media-library.image_optimizers' => []]);
    $admin = User::factory()->create(['is_admin' => true, 'email_verified_at' => $verified ? now() : null]);
    $this->actingAs($admin);
    $draft = Listing::factory()->for($admin, 'seller')->create(['status' => ListingStatus::Draft]);
    $published = Listing::factory()->for($admin, 'seller')->create(['status' => ListingStatus::Published]);
    $withdrawn = Listing::factory()->for($admin, 'seller')->create(['status' => ListingStatus::Withdrawn]);
    $first = $draft->addPhoto(UploadedFile::fake()->image('first.jpg'));
    $second = $draft->addPhoto(UploadedFile::fake()->image('second.jpg'));
    $snapshot = fn () => [
        Listing::orderBy('id')->get()->map->getAttributes()->all(),
        $draft->media()->ordered()->get()->map->getAttributes()->all(),
        collect(Storage::disk('public')->allFiles())->mapWithKeys(fn ($path) => [$path => md5(Storage::disk('public')->get($path))])->all(),
    ];
    $before = $snapshot();
    $deny = function ($response) use ($verified) {
        $verified ? $response->assertForbidden() : $response->assertRedirect(route('verification.notice'));
    };

    $deny($this->get(route('listings.mine')));
    $deny($this->get(route('listings.create')));
    $deny($this->post(route('listings.store'), ['status' => 'draft']));
    $deny($this->get(route('listings.edit', $draft->slug)));
    $deny($this->put(route('listings.update', $draft->slug), ['description' => 'Changed']));
    $deny($this->post(route('listings.publish', $draft->slug)));
    $deny($this->post(route('listings.publish', $withdrawn->slug)));
    $deny($this->delete(route('listings.withdraw', $published->slug)));
    $deny($this->post(route('listings.sold', $published->slug)));
    $deny($this->post(route('listings.photos.store', $draft->slug), ['photos' => [UploadedFile::fake()->image('new.jpg')]]));
    $deny($this->put(route('listings.photos.cover', [$draft->slug, $second->id])));
    $deny($this->delete(route('listings.photos.destroy', [$draft->slug, $first->id])));
    $this->delete(route('listings.destroy', $draft->slug))->assertForbidden();

    expect($snapshot())->toBe($before);
})->with([true, false]);

test('administrator previews and navigation omit seller actions', function (bool $verified) {
    $admin = User::factory()->create(['is_admin' => true, 'email_verified_at' => $verified ? now() : null]);
    $draft = Listing::factory()->for($admin, 'seller')->create(['status' => ListingStatus::Draft]);

    $this->actingAs($admin)->get(route('dashboard'))->assertOk()
        ->assertSee('No published vehicle adverts yet.')
        ->assertDontSee(route('listings.create'))->assertDontSee(route('listings.mine'))
        ->assertDontSee('Sell your car')->assertDontSee('My listings')
        ->assertSee(route('favorites.index'))->assertSee(route('profile.edit'))->assertSee(route('search-histories.index'));
    $this->get(route('listings.show', $draft->slug))->assertOk()->assertSee('Private preview')
        ->assertDontSee(route('listings.edit', $draft->slug))->assertDontSee('Manage this advert');
})->with([true, false]);

test('administrator ownership never grants seller abilities', function (bool $verified) {
    $admin = User::factory()->create(['is_admin' => true, 'email_verified_at' => $verified ? now() : null]);
    $listing = Listing::factory()->for($admin, 'seller')->create(['status' => ListingStatus::Published]);

    expect($admin->can('create', Listing::class))->toBeFalse();
    foreach (['update', 'delete', 'withdraw', 'markAsSold'] as $ability) {
        expect($admin->can($ability, $listing))->toBeFalse();
    }
    foreach ([ListingStatus::Draft, ListingStatus::Withdrawn] as $status) {
        $listing->status = $status;
        expect($admin->can('publish', $listing))->toBeFalse();
    }
})->with([true, false]);
