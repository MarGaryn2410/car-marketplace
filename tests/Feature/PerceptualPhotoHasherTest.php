<?php

use App\Services\PerceptualPhotoHasher;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;

beforeEach(function () {
    Storage::fake('public');
    config(['marketplace.image_analysis.python_binary' => PHP_BINARY, 'marketplace.image_analysis.timeout' => 7]);
});

test('perceptual hashing sends one argument array with all canonical storage paths and a timeout', function () {
    Storage::disk('public')->put('hash tests/one.jpg', 'one');
    Storage::disk('public')->put('hash tests/two.jpg', 'two');
    $first = realpath(Storage::disk('public')->path('hash tests/one.jpg'));
    $second = realpath(Storage::disk('public')->path('hash tests/two.jpg'));
    Process::fake(fn () => Process::result(json_encode([
        ['path' => $second, 'phash' => 'fedcba9876543210', 'error' => null],
        ['path' => $first, 'phash' => '0001020304050607', 'error' => null],
    ], JSON_THROW_ON_ERROR)));

    $hashes = app(PerceptualPhotoHasher::class)->hash([$first, $second]);

    expect($hashes)->toBe([$first => '0001020304050607', $second => 'fedcba9876543210']);
    Process::assertRanTimes(fn (PendingProcess $process): bool => $process->command === [
        PHP_BINARY, base_path('tools/image_analysis/phash.py'), $first, $second,
    ] && $process->timeout === 7, 1);
});

test('a missing interpreter leaves hashes null without starting a process', function (string $binary) {
    Storage::disk('public')->put('photo.jpg', 'image');
    $path = Storage::disk('public')->path('photo.jpg');
    config(['marketplace.image_analysis.python_binary' => $binary]);
    Process::fake();
    Log::spy();

    expect(app(PerceptualPhotoHasher::class)->hash([$path]))->toBe([$path => null]);

    Process::assertNothingRan();
    Log::shouldHaveReceived('warning')->once();
})->with(['', 'missing-python-interpreter.exe']);

test('paths outside storage missing files and directories are never sent to Python', function () {
    $paths = [base_path('README.md'), storage_path('missing-image.jpg'), storage_path()];
    Process::fake();

    expect(app(PerceptualPhotoHasher::class)->hash($paths))->toBe(array_fill_keys($paths, null));

    Process::assertNothingRan();
});

test('resolved symlinks cannot escape the storage boundary', function () {
    $link = Storage::disk('public')->path('outside-link.jpg');
    if (! @symlink(base_path('README.md'), $link)) {
        $this->markTestSkipped('Creating symlinks is unavailable for this account.');
    }
    Process::fake();

    expect(app(PerceptualPhotoHasher::class)->hash([$link]))->toBe([$link => null]);

    Process::assertNothingRan();
});

test('empty batches do not start Python', function () {
    Process::fake();

    expect(app(PerceptualPhotoHasher::class)->hash([]))->toBe([]);

    Process::assertNothingRan();
});

test('a nonzero Python exit leaves hashes null and logs a warning', function () {
    Storage::disk('public')->put('photo.jpg', 'image');
    $path = Storage::disk('public')->path('photo.jpg');
    Process::fake(fn () => Process::result(errorOutput: 'ModuleNotFoundError', exitCode: 1));
    Log::spy();

    expect(app(PerceptualPhotoHasher::class)->hash([$path]))->toBe([$path => null]);

    Process::assertRanTimes(fn (): bool => true, 1);
    Log::shouldHaveReceived('warning')->once();
});

test('timeouts and process startup errors are caught and logged', function (bool $timeout) {
    Storage::disk('public')->put('photo.jpg', 'image');
    $path = Storage::disk('public')->path('photo.jpg');
    $called = 0;
    Process::fake(function () use ($timeout, &$called) {
        $called++;
        if ($timeout) {
            throw new ProcessTimedOutException(new SymfonyProcess([PHP_BINARY], timeout: 7), ProcessTimedOutException::TYPE_GENERAL);
        }

        throw new RuntimeException('Interpreter cannot be started.');
    });
    Log::spy();

    expect(app(PerceptualPhotoHasher::class)->hash([$path]))->toBe([$path => null]);

    expect($called)->toBe(1);
    Log::shouldHaveReceived('warning')->once();
})->with(['timeout' => true, 'startup error' => false]);

test('invalid JSON or invalid result schemas never become stored hashes', function (string $responseType) {
    Storage::disk('public')->put('photo.jpg', 'image');
    $path = realpath(Storage::disk('public')->path('photo.jpg'));
    $row = ['path' => $path, 'phash' => '0001020304050607', 'error' => null];
    $output = match ($responseType) {
        'invalid JSON' => 'not JSON',
        'wrong container' => json_encode($row, JSON_THROW_ON_ERROR),
        'missing file' => '[]',
        'unknown path' => json_encode([array_replace($row, ['path' => base_path('README.md')])], JSON_THROW_ON_ERROR),
        'invalid hash' => json_encode([array_replace($row, ['phash' => 'not-a-hash'])], JSON_THROW_ON_ERROR),
        'missing error' => json_encode([['path' => $path, 'phash' => $row['phash']]], JSON_THROW_ON_ERROR),
        'contradictory result' => json_encode([array_replace($row, ['error' => 'unreadable'])], JSON_THROW_ON_ERROR),
    };
    Process::fake(fn () => Process::result($output));
    Log::spy();

    expect(app(PerceptualPhotoHasher::class)->hash([$path]))->toBe([$path => null]);

    Log::shouldHaveReceived('warning')->once();
})->with(['invalid JSON', 'wrong container', 'missing file', 'unknown path', 'invalid hash', 'missing error', 'contradictory result']);

test('duplicate response paths cannot assign one images hash to another image', function () {
    Storage::disk('public')->put('one.jpg', 'one');
    Storage::disk('public')->put('two.jpg', 'two');
    $first = realpath(Storage::disk('public')->path('one.jpg'));
    $second = realpath(Storage::disk('public')->path('two.jpg'));
    $row = ['path' => $first, 'phash' => '0001020304050607', 'error' => null];
    Process::fake(fn () => Process::result(json_encode([$row, $row], JSON_THROW_ON_ERROR)));
    Log::spy();

    expect(app(PerceptualPhotoHasher::class)->hash([$first, $second]))->toBe([$first => null, $second => null]);

    Log::shouldHaveReceived('warning')->once();
});

test('an unreadable image leaves only its own hash null', function () {
    Storage::disk('public')->put('good.jpg', 'good');
    Storage::disk('public')->put('bad.jpg', 'bad');
    $good = realpath(Storage::disk('public')->path('good.jpg'));
    $bad = realpath(Storage::disk('public')->path('bad.jpg'));
    Process::fake(fn () => Process::result(json_encode([
        ['path' => $good, 'phash' => '0001020304050607', 'error' => null],
        ['path' => $bad, 'phash' => null, 'error' => 'UnidentifiedImageError'],
    ], JSON_THROW_ON_ERROR)));
    Log::spy();

    expect(app(PerceptualPhotoHasher::class)->hash([$good, $bad]))->toBe([$good => '0001020304050607', $bad => null]);

    Log::shouldHaveReceived('warning')->once();
});
