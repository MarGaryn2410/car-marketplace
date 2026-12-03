<?php

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    config(['media-library.image_driver' => 'gd', 'media-library.image_optimizers' => []]);
});

test('duplicate review requires a verified administrator', function () {
    $urls = [route('admin.duplicates.index'), route('admin.duplicates.show', str_repeat('a', 64))];

    foreach ($urls as $url) {
        $this->get($url)->assertRedirect(route('login'));
    }
    $this->actingAs(User::factory()->create());
    foreach ($urls as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->actingAs(User::factory()->unverified()->create(['is_admin' => true]));
    foreach ($urls as $url) {
        $this->get($url)->assertRedirect(route('verification.notice'));
    }
});

test('duplicate review groups original files across distinct adverts including private adverts', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $first = Listing::factory()->create(['status' => ListingStatus::Hidden]);
    $second = Listing::factory()->create(['status' => ListingStatus::Draft]);
    $original = UploadedFile::fake()->image('original.jpg');
    $bytes = file_get_contents($original->getPathname());
    $firstPhoto = $first->addPhoto(UploadedFile::fake()->createWithContent('first.jpg', $bytes));
    $first->addPhoto(UploadedFile::fake()->createWithContent('repeated.jpg', $bytes));
    $secondPhoto = $second->addPhoto(UploadedFile::fake()->createWithContent('second.jpg', $bytes));
    $hash = hash('sha256', $bytes);

    $this->actingAs($admin)->get(route('admin.duplicates.index'))->assertOk()
        ->assertViewHas('groups', fn ($groups): bool => $groups->total() === 1
            && (int) $groups->first()->listing_count === 2 && $groups->perPage() === 20);
    $this->get(route('admin.duplicates.show', $hash))->assertOk()
        ->assertSee(route('listings.show', $first->slug))->assertSee(route('listings.show', $second->slug))
        ->assertSee('not establish fraud')
        ->assertViewHas('photos', fn ($photos): bool => $photos->total() === 3 && $photos->perPage() === 12);

    expect($first->fresh()->status)->toBe(ListingStatus::Hidden);
    expect($second->fresh()->status)->toBe(ListingStatus::Draft);
    Storage::disk('public')->assertExists($firstPhoto->getPathRelativeToRoot());
    Storage::disk('public')->assertExists($secondPhoto->getPathRelativeToRoot());
});

test('single advert repetitions missing hashes and other collections do not create duplicate groups', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $first = Listing::factory()->create();
    $second = Listing::factory()->create();
    $original = UploadedFile::fake()->image('original.jpg');
    $bytes = file_get_contents($original->getPathname());
    $hash = hash('sha256', $bytes);
    $first->addPhoto(UploadedFile::fake()->createWithContent('first.jpg', $bytes));
    $first->addPhoto(UploadedFile::fake()->createWithContent('repeat.jpg', $bytes));
    $missing = $second->addPhoto(UploadedFile::fake()->createWithContent('missing.jpg', $bytes));
    $missing->sha256 = null;
    $missing->save();
    $avatar = $admin->addMedia(UploadedFile::fake()->createWithContent('avatar.jpg', $bytes))
        ->withProperties(['sha256' => $hash])->toMediaCollection('avatar', 'public');

    $this->actingAs($admin)->get(route('admin.duplicates.index'))->assertOk()
        ->assertSee('No exact photo matches')->assertViewHas('groups', fn ($groups): bool => $groups->total() === 0);
    $this->get(route('admin.duplicates.show', $hash))->assertNotFound();
    $this->get(route('admin.duplicates.show', 'invalid-hash'))->assertNotFound();

    $this->assertModelExists($avatar);
});
