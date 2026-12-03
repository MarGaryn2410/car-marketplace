<?php

use App\Models\Listing;
use App\Models\ListingPriceChange;
use Illuminate\Database\QueryException;

test('price history preserves exact euro cents and the recording time for its listing', function () {
    $listing = Listing::factory()->create();

    $change = $listing->priceChanges()->create([
        'price_cents' => 1299950,
        'recorded_at' => '2026-11-07 12:00:00',
    ])->fresh();

    expect($change->price_cents)->toBe(1299950);
    expect($change->recorded_at->format('Y-m-d H:i:s'))->toBe('2026-11-07 12:00:00');
    expect($change->listing->is($listing))->toBeTrue();
    expect($listing->priceChanges->modelKeys())->toBe([$change->id]);
});

test('a listing price timeline is ordered by recording time with stable ties', function () {
    $listing = Listing::factory()->create();
    $laterChange = ListingPriceChange::factory()->for($listing)->create([
        'price_cents' => 1100000,
        'recorded_at' => '2026-11-07 12:00:00',
    ]);
    $initialChange = ListingPriceChange::factory()->for($listing)->create([
        'price_cents' => 1300000,
        'recorded_at' => '2026-11-06 12:00:00',
    ]);
    $sameTimeChange = ListingPriceChange::factory()->for($listing)->create([
        'price_cents' => 1200000,
        'recorded_at' => '2026-11-06 12:00:00',
    ]);

    expect($listing->priceChanges->modelKeys())
        ->toBe([$initialChange->id, $sameTimeChange->id, $laterChange->id]);
});

test('deleting a listing removes its price history and preserves other listings history', function () {
    $change = ListingPriceChange::factory()->create();
    $otherChange = ListingPriceChange::factory()->create();

    $change->listing->delete();

    $this->assertModelMissing($change);
    $this->assertModelExists($otherChange);
    $this->assertModelExists($otherChange->listing);
});

test('price history cannot reference a missing listing', function () {
    $listing = Listing::factory()->create();
    $listing->delete();

    expect(fn () => ListingPriceChange::create([
        'listing_id' => $listing->id,
        'price_cents' => 1000000,
        'recorded_at' => '2026-11-07 12:00:00',
    ]))->toThrow(QueryException::class);
});
