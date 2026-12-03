<?php

namespace App\Http\Controllers;

use App\Enums\ListingStatus;
use App\Models\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class FavoriteController extends Controller
{
    public function index(Request $request): View
    {
        $favorites = $request->user()->favoriteListings();
        $savedCount = (clone $favorites)->count();
        $listings = $favorites->where('status', ListingStatus::Published)
            ->with(['make', 'carModel', 'media'])
            ->orderByPivot('created_at', 'desc')
            ->orderByDesc('listings.id')
            ->paginate(12);

        return view('favorites.index', [
            'listings' => $listings,
            'unavailableCount' => max(0, $savedCount - $listings->total()),
        ]);
    }

    public function store(Request $request, Listing $listing): RedirectResponse
    {
        abort_unless(Gate::allows('favorite', $listing), 404);
        $now = now();
        DB::table('favorites')->insertOrIgnore([
            'user_id' => $request->user()->id,
            'listing_id' => $listing->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return back()->with('status', 'Advert saved to your favourites.');
    }

    public function destroy(Request $request, Listing $listing): RedirectResponse
    {
        $request->user()->favoriteListings()->detach($listing->id);

        return back()->with('status', 'Advert removed from your favourites.');
    }
}
