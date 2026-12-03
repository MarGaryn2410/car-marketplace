<?php

namespace App\Http\Controllers;

use App\Enums\ListingStatus;
use App\Models\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ListingPublicationController extends Controller
{
    public function store(Listing $listing): RedirectResponse
    {
        DB::transaction(function () use ($listing): void {
            $current = Listing::whereKey($listing->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('publish', $current);

            if (! $current->make->is_active || ! $current->carModel->is_active || $current->carModel->make_id !== $current->make_id) {
                throw ValidationException::withMessages(['publication' => 'Choose an active make and matching model before publishing.']);
            }

            if (! $current->media()->where('collection_name', Listing::PHOTO_COLLECTION)->exists()) {
                throw ValidationException::withMessages(['publication' => 'Add at least one vehicle photo before publishing.']);
            }

            $current->status = ListingStatus::Published;
            $current->published_at ??= now();
            $current->save();
        });

        return redirect()->route('listings.show', $listing->slug)->with('status', 'Your advert is now published.');
    }

    public function destroy(Listing $listing): RedirectResponse
    {
        DB::transaction(function () use ($listing): void {
            $current = Listing::whereKey($listing->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('withdraw', $current);
            $current->status = ListingStatus::Withdrawn;
            $current->save();
        });

        return redirect()->route('listings.edit', $listing->slug)->with('status', 'Advert withdrawn from public browsing.');
    }
}
