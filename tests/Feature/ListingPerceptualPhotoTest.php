<?php

use App\Models\Listing;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    config([
        'media-library.image_driver' => 'gd', 'media-library.image_optimizers' => [],
        'marketplace.image_analysis.python_binary' => PHP_BINARY,
    ]);
});

test('one upload hashes all new stored photos in one process and leaves older photos untouched', function () {
    $listing = Listing::factory()->create();
    $older = $listing->addPhoto(UploadedFile::fake()->image('older.jpg'));
    $olderBytes = Storage::disk('public')->get($older->getPathRelativeToRoot());
    $first = UploadedFile::fake()->image('first.jpg');
    $second = UploadedFile::fake()->image('second.jpg');
    $sha256 = [hash_file('sha256', $first->getPathname()), hash_file('sha256', $second->getPathname())];
    $paths = [];
    $storedBytes = [];
    Process::fake(function (PendingProcess $process) use (&$paths, &$storedBytes) {
        $paths = array_slice($process->command, 2);
        foreach ($paths as $path) {
            $storedBytes[$path] = hash_file('sha256', $path);
        }

        return Process::result(json_encode(array_map(fn (string $path): array => [
            'path' => $path, 'phash' => '0001020304050607', 'error' => null,
        ], $paths), JSON_THROW_ON_ERROR));
    });

    $this->actingAs($listing->seller)->post(route('listings.photos.store', $listing->slug), ['photos' => [$first, $second]])
        ->assertRedirect(route('listings.edit', $listing->slug).'#vehicle-photos');

    $new = $listing->media()->whereKeyNot($older->id)->orderBy('id')->get();
    expect($new)->toHaveCount(2);
    expect($new->pluck('phash')->all())->toBe(['0001020304050607', '0001020304050607']);
    expect($new->pluck('sha256')->all())->toBe($sha256);
    expect($paths)->toHaveCount(2)->not->toContain(realpath($older->getPath()));
    foreach ($storedBytes as $path => $hash) {
        expect(hash_file('sha256', $path))->toBe($hash);
    }
    expect($older->fresh()->phash)->toBeNull();
    expect(Storage::disk('public')->get($older->getPathRelativeToRoot()))->toBe($olderBytes);
    Process::assertRanTimes(fn (): bool => true, 1);
});

test('uploads still succeed when the interpreter is not configured', function () {
    config(['marketplace.image_analysis.python_binary' => null]);
    $listing = Listing::factory()->create();
    Process::fake();

    $this->actingAs($listing->seller)->post(route('listings.photos.store', $listing->slug), [
        'photos' => [UploadedFile::fake()->image('car.jpg')],
    ])->assertRedirect(route('listings.edit', $listing->slug).'#vehicle-photos');

    $photo = $listing->media()->sole();
    expect($photo->phash)->toBeNull();
    expect($photo->sha256)->not->toBeNull();
    Storage::disk('public')->assertExists($photo->getPathRelativeToRoot());
    Process::assertNothingRan();
});

test('uploads still succeed if Python fails or returns invalid JSON', function (string $output, int $exitCode) {
    $listing = Listing::factory()->create();
    Process::fake(fn () => Process::result($output, exitCode: $exitCode));

    $this->actingAs($listing->seller)->post(route('listings.photos.store', $listing->slug), [
        'photos' => [UploadedFile::fake()->image('car.jpg')],
    ])->assertRedirect(route('listings.edit', $listing->slug).'#vehicle-photos');

    $photo = $listing->media()->sole();
    expect($photo->phash)->toBeNull();
    Storage::disk('public')->assertExists($photo->getPathRelativeToRoot());
    Process::assertRanTimes(fn (): bool => true, 1);
})->with(['failed process' => ['', 1], 'invalid output' => ['not JSON', 0]]);

test('a failed hash persistence write does not reject an otherwise successful upload', function () {
    $listing = Listing::factory()->create();
    Process::fake(fn (PendingProcess $process) => Process::result(json_encode([
        ['path' => $process->command[2], 'phash' => '0001020304050607', 'error' => null],
    ], JSON_THROW_ON_ERROR)));
    $failed = false;
    DB::listen(function (QueryExecuted $query) use (&$failed): void {
        if (! $failed && str_starts_with($query->sql, 'update "media" set "phash"')) {
            $failed = true;
            throw new RuntimeException('Simulated hash persistence failure.');
        }
    });
    Log::spy();

    $this->actingAs($listing->seller)->post(route('listings.photos.store', $listing->slug), [
        'photos' => [UploadedFile::fake()->image('car.jpg')],
    ])->assertRedirect(route('listings.edit', $listing->slug).'#vehicle-photos');

    expect($failed)->toBeTrue();
    $photo = $listing->media()->sole();
    Storage::disk('public')->assertExists($photo->getPathRelativeToRoot());
    Log::shouldHaveReceived('warning')->once();
});
