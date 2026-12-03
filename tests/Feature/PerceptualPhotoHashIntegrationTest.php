<?php

use App\Models\Listing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

test('the real Python environment hashes a newly uploaded photo when available', function () {
    $binary = config('marketplace.image_analysis.python_binary') ?: base_path(
        PHP_OS_FAMILY === 'Windows' ? 'tools/image_analysis/.venv/Scripts/python.exe' : 'tools/image_analysis/.venv/bin/python'
    );
    if (! is_file($binary)) {
        $this->markTestSkipped('The optional pHash Python environment is not installed.');
    }
    try {
        $probe = Process::timeout(30)->run([$binary, '-c', 'import PIL, imagehash, numpy, scipy, pywt']);
    } catch (Throwable) {
        $this->markTestSkipped('The optional Python environment cannot be started.');
    }
    if (! $probe->successful()) {
        $this->markTestSkipped('The optional Python environment cannot import the required packages.');
    }

    Storage::fake('public');
    config([
        'media-library.image_driver' => 'gd', 'media-library.image_optimizers' => [],
        'marketplace.image_analysis.python_binary' => $binary,
    ]);
    $listing = Listing::factory()->create();
    $upload = UploadedFile::fake()->image('integration.jpg', 160, 90);
    $sha256 = hash_file('sha256', $upload->getPathname());

    $this->actingAs($listing->seller)->post(route('listings.photos.store', $listing->slug), ['photos' => [$upload]])
        ->assertRedirect(route('listings.edit', $listing->slug).'#vehicle-photos');

    $photo = $listing->media()->sole();
    expect($photo->phash)->toMatch('/\A[0-9a-f]{16}\z/');
    expect($photo->sha256)->toBe($sha256);
    Storage::disk('public')->assertExists($photo->getPathRelativeToRoot());
});
