<?php

use App\Enums\ListingStatus;
use App\Models\Listing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('public');
    config(['media-library.image_driver' => 'gd', 'media-library.image_optimizers' => []]);
});

function privatePhotoFixture(int $orientation): string
{
    $image = imagecreatetruecolor(80, 40);
    imagefilledrectangle($image, 0, 0, 39, 39, imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 40, 0, 79, 39, imagecolorallocate($image, 0, 0, 255));
    ob_start();
    imagejpeg($image, null, 100);
    $jpeg = ob_get_clean();
    // Synthetic TIFF: orientation plus a GPS IFD containing a latitude reference.
    $tiff = 'II'.pack('vV', 42, 8).pack('v', 2)
        .pack('vvV', 0x0112, 3, 1).pack('v', $orientation)."\0\0"
        .pack('vvVV', 0x8825, 4, 1, 38).pack('V', 0)
        .pack('v', 1).pack('vvV', 1, 2, 2)."N\0\0\0".pack('V', 0);
    $exif = "Exif\0\0".$tiff;

    return substr($jpeg, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
}

test('new photos discard EXIF and filenames while retaining the uploaded-byte hash', function () {
    $listing = Listing::factory()->create();
    $bytes = privatePhotoFixture(6);
    $upload = UploadedFile::fake()->createWithContent('My-Home-GPS-Photo.jpg', $bytes);
    $inputExif = exif_read_data($upload->getPathname(), null, true);
    expect($inputExif['IFD0']['Orientation'])->toBe(6);
    expect($inputExif['GPS']['GPSLatitudeRef'])->toBe('N');

    $media = $listing->addPhoto($upload)->fresh();

    expect($media->sha256)->toBe(hash('sha256', $bytes));
    expect(Str::isUuid(pathinfo($media->file_name, PATHINFO_FILENAME)))->toBeTrue();
    expect($media->name)->toBe(pathinfo($media->file_name, PATHINFO_FILENAME));
    foreach (['', 'preview', 'large'] as $conversion) {
        $path = $media->getPath($conversion);
        expect(file_get_contents($path))->not->toContain("Exif\0\0");
        $exif = @exif_read_data($path, null, true) ?: [];
        expect($exif)->not->toHaveKeys(['GPS', 'IFD0']);
    }
    expect(hash_file('sha256', $media->getPath()))->not->toBe($media->sha256);
    expect(getimagesize($media->getPath())[0])->toBe(40);
    expect(getimagesize($media->getPath())[1])->toBe(80);
});

test('JPEG orientation is applied including mirrored phone orientations', function (int $orientation, int $width, int $height, bool $redTopLeft) {
    $listing = Listing::factory()->create();

    $media = $listing->addPhoto(UploadedFile::fake()->createWithContent('phone.jpg', privatePhotoFixture($orientation)));

    $image = imagecreatefromjpeg($media->getPath());
    expect(imagesx($image))->toBe($width);
    expect(imagesy($image))->toBe($height);
    $color = imagecolorsforindex($image, imagecolorat($image, 5, 5));
    expect($color['red'] > $color['blue'])->toBe($redTopLeft);
})->with([
    [1, 80, 40, true], [2, 80, 40, false], [3, 80, 40, false], [4, 80, 40, true],
    [5, 40, 80, true], [6, 40, 80, true], [7, 40, 80, false], [8, 40, 80, false],
]);

test('the public gallery links only to large conversions and never falls back to originals', function () {
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);
    $photo = $listing->addPhoto(UploadedFile::fake()->image('car.jpg'))->fresh();

    $this->get(route('listings.show', $listing->slug))->assertOk()
        ->assertSee($photo->getUrl('large'))->assertDontSee($photo->getUrl());
    $photo->generated_conversions = [];
    $photo->save();

    $this->get(route('listings.show', $listing->slug))->assertOk()
        ->assertSee('Photo temporarily unavailable.')->assertDontSee($photo->getUrl());
});

test('PNG and WebP EXIF orientation is applied and metadata is removed', function (string $format) {
    $jpeg = privatePhotoFixture(6);
    $tiff = substr($jpeg, 12, unpack('n', substr($jpeg, 4, 2))[1] - 8);
    $image = imagecreatefromstring($jpeg);
    ob_start();
    if ($format === 'png') {
        imagepng($image);
    } else {
        imagewebp($image, null, 100);
    }
    $encoded = ob_get_clean();
    if ($format === 'png') {
        $chunk = pack('N', strlen($tiff)).'eXIf'.$tiff.pack('N', crc32('eXIf'.$tiff));
        $encoded = substr($encoded, 0, 33).$chunk.substr($encoded, 33);
    } else {
        $extended = 'VP8X'.pack('V', 10)."\x08\0\0\0".substr(pack('V', 79), 0, 3).substr(pack('V', 39), 0, 3);
        $chunks = $extended.substr($encoded, 12).'EXIF'.pack('V', strlen($tiff)).$tiff;
        if (strlen($tiff) % 2 !== 0) {
            $chunks .= "\0";
        }
        $encoded = 'RIFF'.pack('V', strlen($chunks) + 4).'WEBP'.$chunks;
    }
    $listing = Listing::factory()->create();

    $media = $listing->addPhoto(UploadedFile::fake()->createWithContent('phone.'.$format, $encoded));

    expect($media->sha256)->toBe(hash('sha256', $encoded));
    expect(getimagesize($media->getPath())[0])->toBe(40);
    expect(getimagesize($media->getPath())[1])->toBe(80);
    $stored = file_get_contents($media->getPath());
    expect($stored)->not->toContain($format === 'png' ? 'eXIf' : 'EXIF');
})->with(['png', 'webp']);
