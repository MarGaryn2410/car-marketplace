<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Services\CompareListingPhotos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class AdminDuplicatePhotoController extends Controller
{
    public function index(Request $request, CompareListingPhotos $comparison): View
    {
        $groups = $this->photos()->select('sha256')
            ->selectRaw('COUNT(DISTINCT model_id) AS listing_count')
            ->groupBy('sha256')->havingRaw('COUNT(DISTINCT model_id) >= 2')
            ->orderBy('sha256')->paginate(20)->appends($request->except('page'))->fragment('exact-photo-matches');
        $page = LengthAwarePaginator::resolveCurrentPage('similar_page');
        $review = $comparison->review($page);
        $similarPairs = new LengthAwarePaginator($review['pairs'], $review['total'], 20, $page, [
            'path' => route('admin.duplicates.index'), 'pageName' => 'similar_page',
        ]);
        $similarPairs->appends($request->except('similar_page'))->fragment('visually-similar-photos');

        return view('listings.admin-duplicates', [
            'groups' => $groups,
            'similarPairs' => $similarPairs,
            'similarityThreshold' => $review['threshold'],
            'photosWithoutPhash' => $review['missing_hash_count'],
            'photoComparisonCount' => $review['comparison_count'],
        ]);
    }

    public function show(string $sha256): View
    {
        $query = $this->photos()->where('sha256', $sha256);
        abort_unless((clone $query)->distinct()->count('model_id') >= 2, 404);

        return view('listings.admin-duplicate-photos', [
            'sha256' => $sha256,
            'photos' => $query->with(['model.make', 'model.carModel', 'model.seller'])->orderBy('id')->paginate(12),
        ]);
    }

    private function photos(): Builder
    {
        return Media::query()->where('model_type', (new Listing)->getMorphClass())
            ->where('collection_name', Listing::PHOTO_COLLECTION)
            ->whereNotNull('sha256')->where('sha256', '!=', '')
            ->whereIn('model_id', Listing::select('id'));
    }
}
