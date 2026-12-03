# Car Marketplace

A used-car marketplace for Lithuania, built as my bachelor thesis project at Vilnius University Šiauliai Academy.

**Thesis topic:** Development of an E-Service for Enhancing Price Transparency and Advertisement Reliability in the Lithuanian Used Car Market.

The idea is simple. When you look at a used car online, two questions matter most: *is this price reasonable?* and *can I trust this advert?* Big platforms answer the first one only partly (often behind a sign-in), and the second one mostly through manual moderation. This project tries two small, transparent tools for those questions:

1. **An asking-price comparison** on every advert, showing how its price compares with similar cars on the site.
2. **Photo duplicate detection** that helps an administrator spot photos reused across different adverts, a common sign of a copied or fake listing.

Everything else (accounts, adverts, search, favourites, moderation) is there so those two features have a working marketplace around them.

> This is a university prototype, not a production service. See [Limitations](#limitations) before relying on anything it shows.

---

## Features

### For buyers (no account needed)

- **Browse and search adverts.** Filter by make and model, price, production year, mileage, fuel, transmission and county, or search by text. Sort by newest, price or mileage; results are paginated.
- **Pick several models at once.** You can select up to 10 models of one make (for example Toyota Corolla *and* Yaris) in a single search.
- **Full photo gallery without signing in.** Every published photo can be viewed, including in a full-screen gallery. On some big platforms, part of the gallery is locked behind a sign-in.
- **Asking-price comparison on every advert.** See [How the price comparison works](#how-the-price-comparison-works).

### For registered users

- Registration, login, email verification, password reset, a profile and an avatar.
- **Favourites:** save adverts and come back to them later.
- **Recent searches:** your last 15 distinct filtered searches are remembered so you can run them again. Only you can see them. You can delete one or clear them all.
- **Seller phone numbers** are shown only to signed-in users. Seller email addresses are never shown.

### For sellers

- Create an advert as a draft, add vehicle details and up to 12 photos, choose a cover photo, then publish it.
- Withdraw an advert, publish it again, or mark the car as sold.
- Price changes are recorded, so the advert keeps an asking-price history.
- Uploaded photos are re-encoded and stripped of EXIF metadata (including GPS location) and get generated file names.

### For administrators

- **Hide** an advert that breaks the rules, or **release** it back to its owner. A released advert goes back to the owner as withdrawn. It doesn't become public again automatically.
- **Exact duplicate review:** photos with identical files (same SHA-256 fingerprint) across different adverts are listed side by side.
- **Similar-photo review:** photos that *look* the same (same perceptual hash, within a set distance) are listed as "Possible duplicate, for review", with both adverts, their status and the distance between the photos.
- **Makes and models:** add, rename, deactivate or reactivate vehicle makes and models.

Nothing is decided automatically. A matching photo is a hint for a human to look at, never proof of fraud.

### Account deletion

You can delete your account yourself. You enter your password, receive an email with a link that is valid for 30 minutes, and confirm with your password again. Your adverts, photos, favourites and search history are deleted with the account.

---

## How the price comparison works

For each advert, the site looks for other published adverts of the **same make and model** marked as used:

1. **First try:** production year within ±1 year, and mileage within 20% (at least ±15,000 km).
2. **If fewer than 5 comparable adverts are found:** the window widens to ±2 years and 30% mileage (at least ±30,000 km).
3. **If there are still fewer than 5**, no statistics are shown. The panel says there isn't enough data yet.

From the comparable adverts it shows:

- the **median** asking price;
- the **middle 50% range** (lower and upper quartile);
- how far this advert's price is from the median, in euros and percent;
- whether the price is **below**, **within** or **above** the middle range;
- how many adverts were compared, and which years and mileage range were used.

Adverts with the same VIN are counted only once. An optional **"Match fuel and transmission too"** setting narrows the comparison further.

It's an asking-price comparison, **not a valuation**. Asking prices aren't selling prices, and equipment, condition and history can explain a lot of the difference.

## How photo duplicate detection works

Every uploaded photo gets two fingerprints:

- **SHA-256** of the uploaded file catches *exact* copies only. Resizing or re-saving the image changes it completely.
- **A 64-bit perceptual hash (pHash)** of the stored image is calculated by a small Python tool (`tools/image_analysis/phash.py`, using Pillow and ImageHash). Similar-looking images get similar hashes, so resized or re-compressed copies can still match.

The admin page compares photos from different adverts **of the same make and model** and lists pairs whose hash distance is at or below `PHASH_DISTANCE_THRESHOLD` (0–64 bits).

In a small test with one original photo and eight edited copies, the threshold was set to 0. The resized, re-compressed and combined copies were flagged, while cropped and horizontally flipped copies were not. The threshold has **not** been calibrated on a proper dataset. See [Limitations](#limitations).

---

## Tech stack

| Area | Used |
| --- | --- |
| Backend | Laravel 13, PHP 8.4 |
| Database | SQLite (local development) |
| Frontend | Blade, Alpine.js 3, Tailwind CSS 3, built with Vite |
| Authentication | Laravel Breeze |
| Photos | Spatie Laravel Media Library |
| Advert URLs | Spatie Laravel Sluggable |
| Photo hashing | Python 3 with Pillow and ImageHash |
| Tests | Pest (PHP), unittest/pytest (Python) |

Prices are stored as whole euro cents, mileage in kilometres, engine power in kW and engine capacity in cm³. The advert form accepts capacity in litres, such as `1.6`.

---

## Running it locally

### You will need

- PHP 8.4.1 or newer, with the PDO SQLite, GD and EXIF extensions
- Composer 2
- Node.js 20.19+ or 22.12+, and npm
- Python 3, only if you want photo hashing

### Install

```powershell
git clone <this repository>
cd car-marketplace
composer install
npm ci
Copy-Item .env.example .env
php artisan key:generate
```

In `.env`, the defaults below work for local use:

```dotenv
APP_URL=http://localhost:8000
DB_CONNECTION=sqlite
IMAGE_DRIVER=gd
MAIL_MAILER=log
```

Then create the database, link the photo storage and build the frontend:

```powershell
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate --seed
php artisan storage:link
npm run build
php artisan serve
```

Open http://localhost:8000. If you use Laravel Herd, open the Herd address instead and set `APP_URL` to match it. Photo URLs and email links depend on it.

The seeder adds 10 makes and 30 models. It creates no users or adverts.

### Emails

With `MAIL_MAILER=log`, nothing is actually sent. Verification, password-reset and account-deletion emails, with their links, are written to `storage/logs/laravel.log`. To send real emails, fill in the SMTP settings in `.env` and run `php artisan config:clear`.

### Make yourself an administrator

Register, verify your email (the link is in the log file), then run:

```powershell
php artisan marketplace:make-admin your-email@example.com
```

### Optional: a demo seller account

```powershell
php artisan db:seed --class=DemoSellerSeeder
```

This creates `demo-seller@example.com` with the password `demo-password`, and only works when `APP_ENV=local`.

### Optional: photo hashing

Without this step, the site works normally and photos simply get no perceptual hash.

```powershell
python -m venv tools\image_analysis\.venv
.\tools\image_analysis\.venv\Scripts\python.exe -m pip install -r tools\image_analysis\requirements.txt
```

Then add to `.env` (use the full path on your machine, with forward slashes):

```dotenv
PYTHON_BINARY="C:/path/to/car-marketplace/tools/image_analysis/.venv/Scripts/python.exe"
IMAGE_ANALYSIS_TIMEOUT=30
PHASH_DISTANCE_THRESHOLD=0
```

Run `php artisan config:clear` afterwards. If `PHASH_DISTANCE_THRESHOLD` is empty, similar-photo suggestions are switched off. Photos uploaded before you set this up are not hashed afterwards.

### Tests

```powershell
php artisan test
.\tools\image_analysis\.venv\Scripts\python.exe -m pytest tools\image_analysis\test_phash.py -v
```

The PHP tests use an in-memory database and don't touch your local data. On 3 December 2026, 559 PHP tests passed and 1 was skipped (a symlink test that needs permissions Windows didn't allow), and all 7 Python tests passed.

---

## Limitations

These are honest weak points, not a to-do list I'm hiding.

**Price comparison**
- It compares **asking prices on this site only**. It knows nothing about real selling prices, equipment, condition or accident history.
- It needs at least 5 comparable adverts. On a small catalogue, most adverts won't show any comparison.
- With only 5–10 comparables, one unusual advert can move the quartiles noticeably.
- Mileage windows are calculated from each advert's own mileage, so two cars can be comparable for one advert but not for the other.
- Adverts without a VIN can't be de-duplicated, so the same car listed twice is counted twice.
- Its accuracy was never measured against held-out data. It was only checked in a small pilot with six real Toyota Corolla adverts.

**Photo duplicate detection**
- SHA-256 only catches byte-identical files.
- pHash misses **cropped** and **horizontally flipped** copies. In testing, a flipped copy looked as different as a photo of another car.
- The threshold is not calibrated. 0 was used for testing, and the right value needs a proper dataset of hundreds of photos.
- Only adverts with the **same make and model** are compared, so a photo reused under a different model is missed.
- Pairs are computed on every page load. That's fine for a prototype, but it grows quickly with large numbers of photos.
- Photos uploaded before hashing was added have no hash until a backfill is run, and no backfill tool exists yet.

**Security and privacy**
- Photos are stored on Laravel's public disk. Someone who knows the direct file URL can still open a photo of a hidden or unpublished advert.
- Administrators can currently create and publish their own adverts. This was left in for testing and should be removed.
- A VIN is only checked for format, not against any registry. Email verification confirms an email address, not a person or a car.
- Sellers can still write contact details into the free-text description.

**General**
- SQLite is used for development only. A real deployment would need a server database, backups, a real mail service and a proper hosting setup.
- Usability was only tried informally with one person. No structured user study was done.
- The app started from a Laravel blog template. Old blog migrations are kept so existing installs can be upgraded safely.

## Possible next steps

- Calibrate the pHash threshold on a few hundred real photos, and try ORB feature matching for crops and flips.
- Measure price-comparison accuracy with leave-one-out tests, and add more vehicle attributes.
- Protect photo files of non-public adverts and stop administrators from creating adverts.
- Add a backfill command for older photos, and cache similarity results.
- Run a proper usability study with several participants.

---

*Made by Oleksandr Makaida as a bachelor thesis project, Vilnius University Šiauliai Academy, 2026.*
