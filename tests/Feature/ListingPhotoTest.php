<?php

use App\Models\Listing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function () {
    Storage::fake('public');
    config(['media-library.image_driver' => 'gd', 'media-library.image_optimizers' => []]);
});

test('listing photos store their original hash and generate display conversions', function (string $filename) {
    $listing = Listing::factory()->create();
    $photo = UploadedFile::fake()->image($filename, 1600, 900);
    $originalContents = file_get_contents($photo->getPathname());

    $media = $listing->addPhoto($photo)->fresh();

    $this->assertDatabaseHas('media', [
        'id' => $media->id,
        'model_type' => $listing->getMorphClass(),
        'model_id' => $listing->id,
        'collection_name' => 'listing-photos',
        'sha256' => hash('sha256', $originalContents),
        'phash' => null,
    ]);
    expect($media->hasGeneratedConversion('preview'))->toBeTrue();
    expect($media->hasGeneratedConversion('large'))->toBeTrue();
    Storage::disk('public')->assertExists([
        $media->getPathRelativeToRoot(),
        $media->getPathRelativeToRoot('preview'),
        $media->getPathRelativeToRoot('large'),
    ]);
})->with(['JPEG' => 'car.jpg', 'PNG' => 'car.png', 'WebP' => 'car.webp']);

test('media can store a perceptual hash with leading zeroes without changing its exact hash', function () {
    $listing = Listing::factory()->create();
    $photo = UploadedFile::fake()->image('car.jpg');
    $sha256 = hash_file('sha256', $photo->getPathname());
    $media = $listing->addPhoto($photo);

    $media->phash = '0001020304050607';
    $media->save();

    $this->assertDatabaseHas('media', [
        'id' => $media->id,
        'phash' => '0001020304050607',
        'sha256' => $sha256,
    ]);
    expect($media->fresh()->phash)->toBe('0001020304050607');
});

test('identical photo bytes can be matched across listings despite different filenames', function () {
    $firstListing = Listing::factory()->create();
    $secondListing = Listing::factory()->create();
    $photo = UploadedFile::fake()->image('original.jpg');
    $contents = file_get_contents($photo->getPathname());

    $firstMedia = $firstListing->addPhoto($photo);
    $secondMedia = $secondListing->addPhoto(UploadedFile::fake()->createWithContent('renamed.jpg', $contents));

    expect($secondMedia->sha256)->toBe($firstMedia->sha256);
    expect(Media::where('sha256', $firstMedia->sha256)->orderBy('id')->pluck('id')->all())
        ->toBe([$firstMedia->id, $secondMedia->id]);
});

test('different photo bytes produce different stored hashes', function () {
    $listing = Listing::factory()->create();

    $firstMedia = $listing->addPhoto(UploadedFile::fake()->image('first.jpg', 100, 100));
    $secondMedia = $listing->addPhoto(UploadedFile::fake()->image('second.jpg', 200, 100));

    expect($firstMedia->sha256)->not->toBe($secondMedia->sha256);
});

test('the cover follows photo order and changes when the cover is deleted', function () {
    $listing = Listing::factory()->create();
    $firstMedia = $listing->addPhoto(UploadedFile::fake()->image('first.jpg'));
    $secondMedia = $listing->addPhoto(UploadedFile::fake()->image('second.jpg'));

    expect($listing->coverPhoto()->id)->toBe($firstMedia->id);

    Media::setNewOrder([$secondMedia->id, $firstMedia->id]);

    expect($listing->coverPhoto()->id)->toBe($secondMedia->id);
    expect($listing->imageUrl('preview'))->toBe($secondMedia->fresh()->getUrl('preview'));

    $secondMedia->delete();

    expect($listing->coverPhoto()->id)->toBe($firstMedia->id);
});

test('listings without photos have no cover URL', function () {
    $listing = Listing::factory()->create();

    expect($listing->coverPhoto())->toBeNull();
    expect($listing->imageUrl())->toBeNull();
});

test('a missing conversion falls back to the original photo URL', function () {
    $listing = Listing::factory()->create();
    $media = $listing->addPhoto(UploadedFile::fake()->image('car.jpg'));

    expect($listing->imageUrl('not-generated'))->toBe($media->getUrl());
});

test('deleting a listing removes its media records originals and conversions', function () {
    $listing = Listing::factory()->create();
    $otherListing = Listing::factory()->create();
    $photo = $listing->addPhoto(UploadedFile::fake()->image('car.jpg'))->fresh();
    $otherPhoto = $otherListing->addPhoto(UploadedFile::fake()->image('other.jpg'));
    $paths = [
        $photo->getPathRelativeToRoot(),
        $photo->getPathRelativeToRoot('preview'),
        $photo->getPathRelativeToRoot('large'),
    ];

    $listing->delete();

    $this->assertModelMissing($listing);
    $this->assertModelMissing($photo);
    Storage::disk('public')->assertMissing($paths);
    $this->assertModelExists($otherPhoto);
    Storage::disk('public')->assertExists($otherPhoto->getPathRelativeToRoot());
});

test('deleting one photo removes its files and preserves the listing', function () {
    $listing = Listing::factory()->create();
    $photo = $listing->addPhoto(UploadedFile::fake()->image('car.jpg'))->fresh();
    $paths = [
        $photo->getPathRelativeToRoot(),
        $photo->getPathRelativeToRoot('preview'),
        $photo->getPathRelativeToRoot('large'),
    ];

    $photo->delete();

    $this->assertModelMissing($photo);
    $this->assertModelExists($listing);
    Storage::disk('public')->assertMissing($paths);
});

test('non-image uploads are rejected without saving media', function () {
    $listing = Listing::factory()->create();

    expect(fn () => $listing->addPhoto(UploadedFile::fake()->create('document.pdf', 1, 'application/pdf')))
        ->toThrow(ValidationException::class);

    $this->assertDatabaseCount('media', 0);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('oversized photos are rejected without saving media', function () {
    $listing = Listing::factory()->create();
    $photo = UploadedFile::fake()->image('large.jpg')->size(5121);

    expect(fn () => $listing->addPhoto($photo))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('media', 0);
});

test('the thirteenth photo is rejected without replacing existing photos', function () {
    $listing = Listing::factory()->create();

    foreach (range(1, 12) as $number) {
        $listing->addPhoto(UploadedFile::fake()->image("car-{$number}.jpg"));
    }

    expect(fn () => $listing->addPhoto(UploadedFile::fake()->image('extra.jpg')))
        ->toThrow(ValidationException::class);

    $this->assertDatabaseCount('media', 12);
    expect($listing->coverPhoto()->order_column)->toBe(1);
});

test('photos cannot be attached before the listing is saved', function () {
    $listing = new Listing;

    expect(fn () => $listing->addPhoto(UploadedFile::fake()->image('car.jpg')))
        ->toThrow(LogicException::class);

    $this->assertDatabaseCount('media', 0);
});
