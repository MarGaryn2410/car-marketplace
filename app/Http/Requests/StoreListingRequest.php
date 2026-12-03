<?php

namespace App\Http\Requests;

use App\Models\Listing;

class StoreListingRequest extends ListingRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Listing::class) ?? false;
    }
}
