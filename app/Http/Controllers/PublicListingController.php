<?php

namespace App\Http\Controllers;

use App\Enums\FuelType;
use App\Enums\ListingStatus;
use App\Enums\Region;
use App\Enums\Transmission;
use App\Http\Requests\ListingSearchRequest;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\Make;
use App\Services\AskingPriceEstimator;
use App\Services\RecordSearchHistory;
use App\Services\SearchHistoryPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Throwable;

class PublicListingController extends Controller
{
    public function index(ListingSearchRequest $request, RecordSearchHistory $history, SearchHistoryPresenter $presenter): View|RedirectResponse
    {
        $filters = $request->canonicalFilters();

        if ($request->query() != $filters) {
            $request->session()->keep(['status', 'success_message']);

            return redirect()->route('listings.index', $filters);
        }

        if ($request->routeIs('dashboard') && $filters !== []) {
            $request->session()->keep(['status', 'success_message']);

            return redirect()->route('listings.index', $filters);
        }

        $query = Listing::with(['make', 'carModel', 'media'])->where('status', ListingStatus::Published);

        foreach (['make_id', 'fuel_type', 'transmission', 'region'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['car_model_ids'])) {
            $query->whereIn('car_model_id', $filters['car_model_ids']);
        }

        foreach (['min_year' => ['production_year', '>=', 1], 'max_year' => ['production_year', '<=', 1], 'min_price' => ['price_cents', '>=', 100], 'max_price' => ['price_cents', '<=', 100], 'min_mileage' => ['mileage', '>=', 1], 'max_mileage' => ['mileage', '<=', 1]] as $filter => [$column, $operator, $multiplier]) {
            if (isset($filters[$filter])) {
                $query->where($column, $operator, (int) $filters[$filter] * $multiplier);
            }
        }

        if (isset($filters['q'])) {
            $pattern = '%'.$filters['q'].'%';
            $query->where(function (Builder $query) use ($pattern): void {
                $query->whereHas('make', fn (Builder $make): Builder => $make->where('name', 'like', $pattern))
                    ->orWhereHas('carModel', fn (Builder $model): Builder => $model->where('name', 'like', $pattern))
                    ->orWhere('description', 'like', $pattern);
            });
        }

        [$sortColumn, $direction] = match ($filters['sort'] ?? 'newest') {
            'price_asc' => ['price_cents', 'asc'],
            'price_desc' => ['price_cents', 'desc'],
            'mileage_asc' => ['mileage', 'asc'],
            default => ['published_at', 'desc'],
        };

        $listings = $query->orderBy($sortColumn, $direction)->orderByDesc('id')->paginate(12)->appends($filters);
        $favoriteIds = $request->user()?->favoriteListings()
            ->whereIn('listings.id', $listings->getCollection()->modelKeys())->pluck('listings.id')->all() ?? [];

        $viewData = [
            'listings' => $listings,
            'favoriteIds' => $favoriteIds,
            'filters' => $filters,
            'makes' => Make::orderBy('name')->get(),
            'carModels' => CarModel::orderBy('name')->get(),
            'fuelTypes' => FuelType::cases(),
            'transmissions' => Transmission::cases(),
            'regions' => Region::cases(),
        ];

        $advertCounts = Listing::where('status', ListingStatus::Published)
            ->selectRaw('make_id, car_model_id, COUNT(*) AS advert_count')->groupBy('make_id', 'car_model_id')->get();
        $viewData['makeCounts'] = $advertCounts->groupBy('make_id')->map(fn ($counts): int => (int) $counts->sum('advert_count'));
        $modelCounts = $advertCounts->keyBy('car_model_id');
        $viewData['selectorMakeReferences'] = $viewData['makes']->filter(fn ($make): bool => $make->is_active || $make->id === (int) ($filters['make_id'] ?? 0));
        $viewData['selectorModelReferences'] = $viewData['carModels']
            ->filter(fn ($model): bool => $model->is_active || in_array($model->id, $filters['car_model_ids'] ?? [], true))
            ->whereIn('make_id', $viewData['selectorMakeReferences']->modelKeys());
        $modelsByMake = $viewData['selectorModelReferences']->groupBy('make_id');
        $viewData['selectorMakes'] = $viewData['selectorMakeReferences']->map(fn ($make): array => [
            'id' => (string) $make->id,
            'name' => $make->name,
            'count' => $viewData['makeCounts']->get($make->id, 0),
            'models' => $modelsByMake->get($make->id, collect())->map(fn ($model): array => [
                'id' => (string) $model->id,
                'name' => $model->name,
                'count' => (int) ($modelCounts->get($model->id)?->advert_count ?? 0),
            ])->values()->all(),
        ])->values()->all();

        if ($request->routeIs('dashboard')) {
            $viewData['regionCounts'] = Listing::where('status', ListingStatus::Published)
                ->selectRaw('region, COUNT(*) AS advert_count')->groupBy('region')
                ->pluck('advert_count', 'region');

            return view('listings.home', $viewData);
        }

        try {
            $history->record($request->user(), $filters);
        } catch (Throwable $exception) {
            report($exception);
        }

        $viewData['recentSearchEntries'] = collect();
        $viewData['recentSearchUnavailable'] = false;
        if ($request->user() !== null) {
            try {
                $recent = $request->user()->searchHistories()->orderByDesc('last_searched_at')->orderByDesc('id')->limit(3)->get();
                $viewData['recentSearchEntries'] = $presenter->present($recent);
            } catch (Throwable $exception) {
                report($exception);
                $viewData['recentSearchUnavailable'] = true;
            }
        }

        return view('listings.browse', $viewData);
    }

    public function show(Request $request, Listing $listing, AskingPriceEstimator $estimator): View
    {
        abort_unless(Gate::allows('view', $listing), 404);
        $options = $request->validate(['narrow_variants' => ['sometimes', 'boolean']]);

        $listing->load(['make', 'carModel', 'seller', 'media', 'priceChanges'])->loadCount('favoritedBy');
        $listing->seller->loadCount([
            'listings as published_listings_count' => fn (Builder $query): Builder => $query->where('status', ListingStatus::Published),
        ]);
        $sellerListings = Listing::with(['make', 'carModel', 'media'])
            ->where('seller_id', $listing->seller_id)
            ->where('status', ListingStatus::Published)
            ->where('id', '!=', $listing->id)
            ->orderByDesc('published_at')->orderByDesc('id')->limit(3)->get();
        $sellerFavoriteIds = $request->user()?->favoriteListings()
            ->whereIn('listings.id', $sellerListings->modelKeys())->pluck('listings.id')->all() ?? [];

        return view('listings.show', [
            'listing' => $listing,
            'sellerListings' => $sellerListings,
            'sellerFavoriteIds' => $sellerFavoriteIds,
            'isFavorite' => $request->user()?->favoriteListings()->whereKey($listing->id)->exists() ?? false,
            'estimate' => $estimator->estimate($listing, (bool) ($options['narrow_variants'] ?? false)),
        ]);
    }
}
