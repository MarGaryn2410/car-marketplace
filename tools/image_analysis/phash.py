"""Read images without changing them and emit 64-bit perceptual hashes as JSON."""

import argparse
import json
from pathlib import Path
import warnings

from PIL import Image, ImageOps
import imagehash


def compute_phash(path: str | Path) -> str:
    """Shared hashing function for uploads and the later thesis evaluation."""
    with warnings.catch_warnings():
        # Reject excessive decoded dimensions using Pillow's built-in safeguard.
        warnings.simplefilter("error", Image.DecompressionBombWarning)
        with Image.open(path) as image:
            # Apply the phone's orientation tag before analysing its pixels.
            with ImageOps.exif_transpose(image) as upright:
                # imagehash converts to greyscale, resizes to 32 x 32 (8 * 4),
                # and applies a discrete cosine transform (DCT).
                # It compares low-frequency coefficients with their median.
                # An 8 x 8 result contains 64 bits, encoded as 16 hex digits.
                return str(imagehash.phash(upright, hash_size=8, highfreq_factor=4))


def analyse_paths(paths: list[str]) -> list[dict[str, str | None]]:
    results = []
    for path in paths:
        try:
            results.append({"path": path, "phash": compute_phash(path), "error": None})
        except Exception as error:
            # One unreadable image must not prevent the rest of the batch.
            results.append({"path": path, "phash": None, "error": f"{type(error).__name__}: {error}"})
    return results


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("paths", nargs="+", help="Image paths supplied by Laravel")
    arguments = parser.parse_args()
    print(json.dumps(analyse_paths(arguments.paths), ensure_ascii=True))


if __name__ == "__main__":
    main()
