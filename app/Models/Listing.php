<?php

namespace App\Models;

use App\Enums\BodyType;
use App\Enums\FuelType;
use App\Enums\ListingStatus;
use App\Enums\Region;
use App\Enums\Transmission;
use App\Enums\VehicleCondition;
use App\Services\SanitizeListingPhoto;
use Database\Factories\ListingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

class Listing extends Model implements HasMedia
{
    /** @use HasFactory<ListingFactory> */
    use HasFactory;

    use HasSlug;
    use InteractsWithMedia;

    public const PHOTO_COLLECTION = 'listing-photos';

    public const MAX_PHOTOS = 12;

    protected $fillable = [
        'make_id',
        'car_model_id',
        'production_year',
        'mileage',
        'price_cents',
        'fuel_type',
        'transmission',
        'body_type',
        'engine_power_kw',
        'engine_capacity_cc',
        'condition',
        'description',
        'region',
        'contact_phone',
        'vin',
        'technical_inspection_valid_until',
    ];

    protected function casts(): array
    {
        return [
            'production_year' => 'integer',
            'mileage' => 'integer',
            'price_cents' => 'integer',
            'fuel_type' => FuelType::class,
            'transmission' => Transmission::class,
            'body_type' => BodyType::class,
            'engine_power_kw' => 'integer',
            'engine_capacity_cc' => 'integer',
            'condition' => VehicleCondition::class,
            'region' => Region::class,
            'status' => ListingStatus::class,
            'technical_inspection_valid_until' => 'date',
            'published_at' => 'datetime',
            'price_changed_at' => 'datetime',
        ];
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(['make.name', 'carModel.name', 'production_year'])
            ->saveSlugsTo('slug')
            ->slugsShouldBeNoLongerThan(240)
            ->useSuffixOnFirstOccurrence()
            ->usingSuffixGenerator(fn (string $slug, int $iteration): string => Str::lower(Str::random(6)))
            ->doNotGenerateSlugsOnUpdate();
    }

    public function engineCapacityLitres(): ?string
    {
        if ($this->engine_capacity_cc === null) {
            return null;
        }

        return rtrim(rtrim(sprintf('%d.%03d', intdiv($this->engine_capacity_cc, 1000), $this->engine_capacity_cc % 1000), '0'), '.');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PHOTO_COLLECTION)
            ->useDisk('public')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('preview')
            ->width(400)
            ->performOnCollections(self::PHOTO_COLLECTION)
            ->nonQueued();

        $this->addMediaConversion('large')
            ->width(1200)
            ->performOnCollections(self::PHOTO_COLLECTION)
            ->nonQueued();
    }

    public function addPhoto(UploadedFile $photo): Media
    {
        if (! $this->exists) {
            throw new LogicException('Save the listing before adding photos.');
        }

        Validator::make(['photo' => $photo], [
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ])->validate();

        if ($this->media()->where('collection_name', self::PHOTO_COLLECTION)->count() >= self::MAX_PHOTOS) {
            throw ValidationException::withMessages([
                'photo' => 'A listing may have at most 12 photos.',
            ]);
        }

        $sha256 = hash_file('sha256', $photo->getPathname());

        if ($sha256 === false) {
            throw new RuntimeException('Unable to calculate the photo hash.');
        }

        $sanitizedPath = (new SanitizeListingPhoto)->handle($photo);
        $extension = match ($photo->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        };
        $name = (string) Str::uuid();

        try {
            return $this->addMedia($sanitizedPath)
                ->usingName($name)
                ->usingFileName($name.'.'.$extension)
                ->withProperties(['sha256' => $sha256])
                ->toMediaCollection(self::PHOTO_COLLECTION);
        } finally {
            if (is_file($sanitizedPath)) {
                unlink($sanitizedPath);
            }
        }
    }

    public function coverPhoto(): ?Media
    {
        return $this->media()
            ->where('collection_name', self::PHOTO_COLLECTION)
            ->ordered()
            ->orderBy('id')
            ->first();
    }

    public function imageUrl(string $conversionName = ''): ?string
    {
        $media = $this->coverPhoto();

        if (! $media) {
            return null;
        }

        if ($conversionName !== '' && $media->hasGeneratedConversion($conversionName)) {
            return $media->getUrl($conversionName);
        }

        return $media->getUrl();
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorites')->withTimestamps();
    }

    public function priceChanges(): HasMany
    {
        return $this->hasMany(ListingPriceChange::class)
            ->orderBy('recorded_at')
            ->orderBy('id');
    }

    public function make(): BelongsTo
    {
        return $this->belongsTo(Make::class);
    }

    public function carModel(): BelongsTo
    {
        return $this->belongsTo(CarModel::class);
    }
}
