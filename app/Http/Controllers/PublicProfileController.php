<?php

namespace App\Http\Controllers;

use App\Enums\ListingStatus;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicProfileController extends Controller
{
    public function show(Request $request, User $user): View
    {
        $listings = $user->listings()->where('status', ListingStatus::Published)
            ->with(['make', 'carModel', 'media'])
            ->orderByDesc('published_at')->orderByDesc('id')->paginate(12);
        $favoriteIds = $request->user()?->favoriteListings()
            ->whereIn('listings.id', $listings->getCollection()->modelKeys())->pluck('listings.id')->all() ?? [];

        return view('profile.show', [
            'user' => $user->load('media'),
            'listings' => $listings,
            'favoriteIds' => $favoriteIds,
        ]);
    }
}
