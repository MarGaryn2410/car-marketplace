<?php

namespace App\Models;

use Database\Factories\ListingPriceChangeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingPriceChange extends Model
{
    /** @use HasFactory<ListingPriceChangeFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['listing_id', 'price_cents', 'recorded_at'];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
