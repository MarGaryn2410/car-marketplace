<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;
use Throwable;

class SanitizeListingPhoto
{
    public function handle(UploadedFile $photo): string
    {
        $contents = file_get_contents($photo->getPathname());
        $image = imagecreatefromstring($contents);
        if ($image === false) {
            throw new RuntimeException('Unable to decode vehicle photo.');
        }
        $path = tempnam(sys_get_temp_dir(), 'listing-photo-');
        if ($path === false) {
            throw new RuntimeException('Unable to create a temporary photo.');
        }

        try {
            $orientation = $this->orientation($photo, $contents);

            if (in_array($orientation, [2, 5, 7], true)) {
                imageflip($image, IMG_FLIP_HORIZONTAL);
            } elseif ($orientation === 4) {
                imageflip($image, IMG_FLIP_VERTICAL);
            }
            $angle = match ($orientation) {
                3 => 180,
                5, 8 => 90,
                6, 7 => -90,
                default => 0,
            };
            if ($angle !== 0) {
                $image = imagerotate($image, $angle, 0);
                if ($image === false) {
                    throw new RuntimeException('Unable to orient vehicle photo.');
                }
            }
            imagealphablending($image, false);
            imagesavealpha($image, true);

            $saved = match ($photo->getMimeType()) {
                'image/jpeg' => imagejpeg($image, $path, 90),
                'image/png' => imagepng($image, $path),
                'image/webp' => imagewebp($image, $path, 90),
                default => false,
            };
            if (! $saved || filesize($path) === 0) {
                throw new RuntimeException('Unable to encode vehicle photo.');
            }

            return $path;
        } catch (Throwable $exception) {
            unlink($path);
            throw $exception;
        }
    }

    private function orientation(UploadedFile $photo, string $contents): int
    {
        if ($photo->getMimeType() === 'image/jpeg') {
            return (int) ((@exif_read_data($photo->getPathname()) ?: [])['Orientation'] ?? 1);
        }

        // PNG and WebP carry the same TIFF orientation tag inside different chunk containers.
        $png = $photo->getMimeType() === 'image/png';
        $offset = $png ? 8 : 12;
        $length = strlen($contents);
        while ($offset + 8 <= $length) {
            $size = unpack($png ? 'Nsize' : 'Vsize', substr($contents, $offset + ($png ? 0 : 4), 4))['size'];
            $type = substr($contents, $offset + ($png ? 4 : 0), 4);
            if ($size > $length - $offset - 8) {
                return 1;
            }
            if ($type === ($png ? 'eXIf' : 'EXIF')) {
                return $this->tiffOrientation(substr($contents, $offset + 8, $size));
            }
            $offset += $size + ($png ? 12 : 8 + $size % 2);
        }

        return 1;
    }

    private function tiffOrientation(string $data): int
    {
        if (str_starts_with($data, "Exif\0\0")) {
            $data = substr($data, 6);
        }
        if (strlen($data) < 8 || ! in_array(substr($data, 0, 4), ["II\x2a\0", "MM\0\x2a"], true)) {
            return 1;
        }
        $littleEndian = str_starts_with($data, 'II');
        $offset = unpack($littleEndian ? 'V' : 'N', substr($data, 4, 4))[1];
        if ($offset > strlen($data) - 2) {
            return 1;
        }
        $count = unpack($littleEndian ? 'v' : 'n', substr($data, $offset, 2))[1];
        for ($index = 0; $index < $count; $index++) {
            $entry = $offset + 2 + $index * 12;
            if ($entry + 12 > strlen($data)) {
                return 1;
            }
            $tag = unpack($littleEndian ? 'v' : 'n', substr($data, $entry, 2))[1];
            $type = unpack($littleEndian ? 'v' : 'n', substr($data, $entry + 2, 2))[1];
            $items = unpack($littleEndian ? 'V' : 'N', substr($data, $entry + 4, 4))[1];
            if ($tag === 0x0112 && $type === 3 && $items === 1) {
                return unpack($littleEndian ? 'v' : 'n', substr($data, $entry + 8, 2))[1];
            }
        }

        return 1;
    }
}
