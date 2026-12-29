<?php

namespace App\Http\Controllers;

use App\Enums\BodyType;
use App\Enums\FuelType;
use App\Enums\Region;
use App\Enums\Transmission;
use App\Enums\VehicleCondition;
use App\Http\Requests\StoreListingRequest;
use App\Http\Requests\UpdateListingRequest;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\Make;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ListingController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('sell', Listing::class);

        return view('listings.index', [
            'listings' => $request->user()->listings()->with(['make', 'carModel', 'media'])->latest()->paginate(12),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Listing::class);

        return view('listings.create', $this->formData(new Listing));
    }

    public function store(StoreListingRequest $request): RedirectResponse
    {
        $listing = DB::transaction(function () use ($request): Listing {
            $listing = $request->user()->listings()->create($request->safe()->except(['price', 'engine_capacity_litres']));
            $listing->priceChanges()->create(['price_cents' => $listing->price_cents, 'recorded_at' => now()]);

            return $listing;
        });

        return redirect()->route('listings.edit', $listing->slug)->with('status', 'Draft saved. You can now add photos.');
    }

    public function edit(Listing $listing): View
    {
        Gate::authorize('update', $listing);

        $listing->load(['media', 'priceChanges']);

        return view('listings.edit', $this->formData($listing));
    }

    public function update(UpdateListingRequest $request, Listing $listing): RedirectResponse
    {
        DB::transaction(function () use ($request, $listing): void {
            $current = Listing::whereKey($listing->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('update', $current);
            $current->fill($request->safe()->except(['price', 'engine_capacity_litres']));
            $priceChanged = $current->isDirty('price_cents');

            if ($priceChanged) {
                $current->price_changed_at = now();
            }

            $current->save();

            if ($priceChanged) {
                $current->priceChanges()->create([
                    'price_cents' => $current->price_cents,
                    'recorded_at' => $current->price_changed_at,
                ]);
            }
        });

        return redirect()->route('listings.edit', $listing->slug)->with('status', 'Listing saved.');
    }

    public function destroy(Listing $listing): RedirectResponse
    {
        Gate::authorize('delete', $listing);
        $listing->delete();

        return redirect()->route('listings.mine')->with('status', 'Listing deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function formData(Listing $listing): array
    {
        $makes = Make::where(function (Builder $query) use ($listing): void {
            $query->where('is_active', true)->orWhere('id', $listing->make_id);
        })->orderBy('name')->get();

        $carModels = CarModel::whereIn('make_id', $makes->modelKeys())
            ->where(function (Builder $query) use ($listing): void {
                $query->where('is_active', true)->orWhere('id', $listing->car_model_id);
            })->orderBy('name')->get();

        return [
            'listing' => $listing,
            'makes' => $makes,
            'carModels' => $carModels,
            'fuelTypes' => FuelType::cases(),
            'transmissions' => Transmission::cases(),
            'bodyTypes' => BodyType::cases(),
            'conditions' => VehicleCondition::cases(),
            'regions' => Region::cases(),
        ];
    }
}
