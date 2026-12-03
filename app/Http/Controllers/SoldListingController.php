<?php

namespace App\Http\Controllers;

use App\Enums\ListingStatus;
use App\Models\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SoldListingController extends Controller
{
    public function store(Listing $listing): RedirectResponse
    {
        DB::transaction(function () use ($listing): void {
            $current = Listing::whereKey($listing->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('markAsSold', $current);
            $current->status = ListingStatus::Sold;
            $current->save();
        });

        return redirect()->route('listings.edit', $listing->slug)
            ->with('status', 'Advert marked as sold and removed from public browsing.');
    }
}
