<?php

namespace App\Models;

use Database\Factories\SearchHistoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SearchHistory extends Model
{
    /** @use HasFactory<SearchHistoryFactory> */
    use HasFactory;

    protected $fillable = ['filters', 'filters_hash', 'last_searched_at'];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'last_searched_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
