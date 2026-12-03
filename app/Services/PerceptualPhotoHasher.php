<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

class PerceptualPhotoHasher
{
    /**
     * @param  list<string>  $paths
     * @return array<string, string|null> Hashes keyed by the original supplied path.
     */
    public function hash(array $paths): array
    {
        $hashes = array_fill_keys($paths, null);

        if ($paths === []) {
            return $hashes;
        }

        try {
            $allowed = [];
            foreach ($paths as $path) {
                $resolved = $this->storageFile($path);
                if ($resolved === null) {
                    Log::warning('Perceptual photo hash skipped: path is missing or outside storage.');

                    continue;
                }
                $allowed[$path] = $resolved;
            }

            if ($allowed === []) {
                return $hashes;
            }

            $binary = trim((string) config('marketplace.image_analysis.python_binary', ''));
            if ($binary === '' || ! is_file($binary)) {
                Log::warning('Perceptual photo hashing unavailable: configure PYTHON_BINARY with an existing interpreter path.');

                return $hashes;
            }

            $files = array_values(array_unique($allowed));
            $result = Process::timeout(max(1, (int) config('marketplace.image_analysis.timeout', 30)))
                ->run([$binary, base_path('tools/image_analysis/phash.py'), ...$files]);

            if (! $result->successful()) {
                Log::warning('Perceptual photo hashing process failed.', ['exit_code' => $result->exitCode()]);

                return $hashes;
            }

            $rows = json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($rows) || ! array_is_list($rows) || count($rows) !== count($files)) {
                throw new RuntimeException('Unexpected photo hash response shape.');
            }

            $computed = [];
            foreach ($rows as $row) {
                if (! is_array($row) || ! isset($row['path']) || ! is_string($row['path'])
                    || ! in_array($row['path'], $files, true) || array_key_exists($row['path'], $computed)
                    || ! array_key_exists('phash', $row) || ! array_key_exists('error', $row)) {
                    throw new RuntimeException('Unexpected photo hash response path.');
                }

                if (is_string($row['error']) && $row['error'] !== '' && $row['phash'] === null) {
                    Log::warning('Perceptual photo hash skipped: Python could not read an image.');
                    $computed[$row['path']] = null;
                } elseif ($row['error'] === null && is_string($row['phash']) && preg_match('/\A[0-9a-f]{16}\z/', $row['phash']) === 1) {
                    $computed[$row['path']] = $row['phash'];
                } else {
                    throw new RuntimeException('Invalid perceptual hash result.');
                }
            }

            foreach ($allowed as $path => $resolved) {
                $hashes[$path] = $computed[$resolved];
            }
        } catch (Throwable $exception) {
            Log::warning('Perceptual photo hashing failed; photos remain available without a hash.', [
                'exception' => $exception::class,
            ]);
        }

        return $hashes;
    }

    /**
     * @param  list<Media>  $photos  Newly stored photos from one upload request.
     */
    public function storeFor(array $photos): void
    {
        $paths = [];
        foreach ($photos as $photo) {
            try {
                $paths[$photo->id] = $photo->getPath();
            } catch (Throwable $exception) {
                Log::warning('Perceptual photo hash path unavailable.', ['media_id' => $photo->id, 'exception' => $exception::class]);
            }
        }

        $hashes = $this->hash(array_values($paths));
        foreach ($paths as $mediaId => $path) {
            if (($hashes[$path] ?? null) === null) {
                continue;
            }

            try {
                Media::whereKey($mediaId)->whereNull('phash')->update(['phash' => $hashes[$path]]);
            } catch (Throwable $exception) {
                Log::warning('Perceptual photo hash could not be saved.', ['media_id' => $mediaId, 'exception' => $exception::class]);
            }
        }
    }

    private function storageFile(string $path): ?string
    {
        $root = realpath(storage_path());
        $resolved = realpath($path);
        if ($root === false || $resolved === false || ! is_file($resolved)) {
            return null;
        }

        $normalRoot = rtrim(str_replace('\\', '/', $root), '/').'/';
        $normalPath = str_replace('\\', '/', $resolved);
        if (PHP_OS_FAMILY === 'Windows') {
            $normalRoot = strtolower($normalRoot);
            $normalPath = strtolower($normalPath);
        }

        return str_starts_with($normalPath, $normalRoot) ? $resolved : null;
    }
}
