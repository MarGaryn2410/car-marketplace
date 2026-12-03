<?php

namespace App\Http\Requests;

use App\Models\Listing;

class UpdateListingRequest extends ListingRequest
{
    public function authorize(): bool
    {
        $listing = $this->route('listing');

        return $listing instanceof Listing && ($this->user()?->can('update', $listing) ?? false);
    }
}
