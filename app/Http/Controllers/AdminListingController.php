<?php

namespace App\Http\Controllers;

use App\Enums\ListingStatus;
use App\Models\Listing;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AdminListingController extends Controller
{
    public function index(): View
    {
        return view('listings.admin', [
            'listings' => Listing::with(['make', 'carModel', 'seller'])->latest('id')->paginate(20),
        ]);
    }

    public function hide(Request $request, Listing $listing): RedirectResponse
    {
        DB::transaction(function () use ($listing): void {
            $current = Listing::whereKey($listing->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('hide', $current);
            $current->status = ListingStatus::Hidden;
            $current->save();
        });

        return $this->moderationRedirect($request, $listing, 'Advert hidden from public browsing.');
    }

    public function unhide(Request $request, Listing $listing): RedirectResponse
    {
        DB::transaction(function () use ($listing): void {
            $current = Listing::whereKey($listing->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('unhide', $current);
            $current->status = ListingStatus::Withdrawn;
            $current->save();
        });

        return $this->moderationRedirect($request, $listing, 'Advert released. Its owner can review and publish it again.');
    }

    private function moderationRedirect(Request $request, Listing $listing, string $message): RedirectResponse
    {
        $pages = [];
        foreach (['page', 'similar_page'] as $key) {
            $page = filter_var($request->input($key), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);
            if ($page !== false) {
                $pages[$key] = $page;
            }
        }

        $destination = match ($request->input('return_to')) {
            'advert' => route('listings.show', $listing->slug),
            'photo-review' => route('admin.duplicates.index', $pages).'#visually-similar-photos',
            default => route('admin.listings.index'),
        };

        return redirect($destination)->with('status', $message);
    }
}
