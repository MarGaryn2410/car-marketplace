"""Run with the virtual environment: python -m unittest discover -s tools/image_analysis."""

import hashlib
import json
from pathlib import Path
import random
import subprocess
import sys
import tempfile
import unittest

from PIL import Image, ImageDraw

from phash import analyse_paths, compute_phash


def fixture(seed: int) -> Image.Image:
    """Deterministic, varied shapes; no external photos or test dependencies."""
    rng = random.Random(seed)
    image = Image.new("RGB", (320, 240), "white")
    drawing = ImageDraw.Draw(image)
    for _ in range(45):
        x, y = rng.randrange(280), rng.randrange(200)
        colour = tuple(rng.randrange(256) for _ in range(3))
        drawing.rectangle((x, y, x + rng.randrange(10, 40), y + rng.randrange(10, 40)), fill=colour)
    return image


def distance(first: str, second: str) -> int:
    return (int(first, 16) ^ int(second, 16)).bit_count()


class PerceptualHashTest(unittest.TestCase):
    def setUp(self) -> None:
        self.directory = tempfile.TemporaryDirectory()
        self.addCleanup(self.directory.cleanup)
        self.root = Path(self.directory.name)
        self.image = fixture(123)
        self.addCleanup(self.image.close)
        self.original = self.root / "original.png"
        self.image.save(self.original)

    def test_identical_images_have_distance_zero_and_16_hex_digits(self) -> None:
        copy = self.root / "copy.png"
        copy.write_bytes(self.original.read_bytes())
        original_hash = compute_phash(self.original)
        self.assertRegex(original_hash, r"^[0-9a-f]{16}$")
        self.assertEqual(distance(original_hash, compute_phash(copy)), 0)

    def test_resize_and_recompression_stay_close_for_this_fixture(self) -> None:
        resized = self.root / "resized.png"
        recompressed = self.root / "recompressed.jpg"
        with self.image.resize((160, 120), Image.Resampling.LANCZOS) as smaller:
            smaller.save(resized)
        self.image.save(recompressed, quality=65)
        original_hash = compute_phash(self.original)
        # Fixture regression bounds, not the application's review threshold.
        self.assertLessEqual(distance(original_hash, compute_phash(resized)), 8)
        self.assertLessEqual(distance(original_hash, compute_phash(recompressed)), 8)

    def test_clearly_different_fixture_is_far(self) -> None:
        different = self.root / "different.png"
        with fixture(987) as image:
            image.save(different)
        self.assertGreater(distance(compute_phash(self.original), compute_phash(different)), 16)

    def test_all_exif_orientations_hash_like_the_upright_pixels(self) -> None:
        # Lossless PNG keeps this an exact orientation test, without JPEG noise.
        transforms = {
            2: Image.Transpose.FLIP_LEFT_RIGHT,
            3: Image.Transpose.ROTATE_180,
            4: Image.Transpose.FLIP_TOP_BOTTOM,
            5: Image.Transpose.TRANSPOSE,
            6: Image.Transpose.ROTATE_90,
            7: Image.Transpose.TRANSVERSE,
            8: Image.Transpose.ROTATE_270,
        }
        expected = compute_phash(self.original)
        for orientation, transform in transforms.items():
            with self.subTest(orientation=orientation):
                phone = self.root / f"phone-{orientation}.png"
                with self.image.transpose(transform) as stored_pixels:
                    exif = Image.Exif()
                    exif[274] = orientation
                    stored_pixels.save(phone, exif=exif)
                self.assertEqual(compute_phash(phone), expected)

    def test_jpeg_phone_orientation_matches_the_decoded_upright_photo(self) -> None:
        phone = self.root / "phone.jpg"
        upright = self.root / "upright.png"
        with self.image.transpose(Image.Transpose.ROTATE_90) as stored_pixels:
            exif = Image.Exif()
            exif[274] = 6
            stored_pixels.save(phone, quality=90, exif=exif)
        with Image.open(phone) as decoded:
            with decoded.transpose(Image.Transpose.ROTATE_270) as expected_pixels:
                expected_pixels.save(upright, exif=b"")
        self.assertEqual(compute_phash(phone), compute_phash(upright))

    def test_one_bad_file_does_not_break_a_batch_or_change_file_bytes(self) -> None:
        broken = self.root / "broken.jpg"
        broken.write_text("not an image", encoding="utf-8")
        before = hashlib.sha256(self.original.read_bytes()).hexdigest()
        results = analyse_paths([str(broken), str(self.original), str(self.root / "missing.jpg")])
        self.assertIsNone(results[0]["phash"])
        self.assertTrue(results[0]["error"])
        self.assertIsNone(results[1]["error"])
        self.assertEqual(results[1]["phash"], compute_phash(self.original))
        self.assertTrue(results[2]["error"])
        self.assertEqual(hashlib.sha256(self.original.read_bytes()).hexdigest(), before)

    def test_cli_prints_one_json_array_for_multiple_files_with_spaces(self) -> None:
        spaced = self.root / "a photo with spaces.png"
        spaced.write_bytes(self.original.read_bytes())
        missing = self.root / "missing.png"
        result = subprocess.run(
            [sys.executable, str(Path(__file__).with_name("phash.py")), str(spaced), str(missing)],
            capture_output=True, text=True, timeout=30, check=True,
        )
        payload = json.loads(result.stdout)
        self.assertEqual(len(payload), 2)
        self.assertEqual(payload[0]["path"], str(spaced))
        self.assertIsNone(payload[0]["error"])
        self.assertEqual(payload[0]["phash"], compute_phash(self.original))
        self.assertIsNone(payload[1]["phash"])
        self.assertTrue(payload[1]["error"])


if __name__ == "__main__":
    unittest.main()
