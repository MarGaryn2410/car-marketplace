<x-app-layout>
    @php
        $title = $listing->make->name.' '.$listing->carModel->name.' '.$listing->production_year;
        $price = '€'.number_format($listing->price_cents / 100, 2, '.', ' ');
        $specifications = [
            'Production year' => $listing->production_year,
            'Mileage' => number_format($listing->mileage).' km',
            'Fuel' => \Illuminate\Support\Str::headline($listing->fuel_type->value),
            'Transmission' => \Illuminate\Support\Str::headline($listing->transmission->value),
            'Body type' => \Illuminate\Support\Str::headline($listing->body_type->value),
            'Condition' => \Illuminate\Support\Str::headline($listing->condition->value),
            'County' => \Illuminate\Support\Str::headline($listing->region->value),
            'Engine power' => $listing->engine_power_kw ? $listing->engine_power_kw.' kW' : 'Not supplied',
            'Engine capacity' => $listing->engine_capacity_cc ? $listing->engine_capacity_cc.' cm³' : 'Not supplied',
            'Inspection valid until' => $listing->technical_inspection_valid_until?->format('Y-m-d') ?? 'Not supplied',
        ];
    @endphp
    <div class="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-6 sm:px-6 lg:px-8">
        <nav aria-label="Breadcrumb" class="text-sm text-muted">
            <ol class="flex flex-wrap items-center gap-2">
                <li><a href="{{ route('dashboard') }}" class="market-link underline">Home</a></li>
                <li aria-hidden="true">/</li>
                <li><a href="{{ route('listings.index', ['make_id' => $listing->make_id]) }}" class="market-link underline">{{ $listing->make->name }}</a></li>
                <li aria-hidden="true">/</li>
                <li><a href="{{ route('listings.index', ['make_id' => $listing->make_id, 'car_model_id' => $listing->car_model_id]) }}" class="market-link underline">{{ $listing->carModel->name }}</a></li>
                <li aria-hidden="true">/</li>
                <li aria-current="page" class="font-medium text-ink">{{ $listing->production_year }}</li>
            </ol>
        </nav>
        @if($listing->status !== \App\Enums\ListingStatus::Published)
            <p class="rounded-2xl border border-ink bg-paper p-4 font-semibold">Private preview · {{ \Illuminate\Support\Str::headline($listing->status->value) }}. This advert is not publicly visible.</p>
        @endif
        @can('update', $listing)
            <a href="{{ route('listings.edit', $listing->slug) }}" class="market-link self-start underline">Manage this advert</a>
        @endcan
        @canany(['hide', 'unhide'], $listing)
            <div class="flex flex-wrap gap-3"><x-admin-listing-actions :listing="$listing" context="advert" /></div>
        @endcanany
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="flex min-w-0 flex-col gap-6">
                @include('listings.gallery', ['title' => $title, 'price' => $price])
                <section class="market-card flex flex-col gap-5 p-5 sm:p-7" aria-labelledby="advert-title">
                    <div class="flex flex-col gap-2">
                        <h1 id="advert-title" class="break-words text-2xl font-bold sm:text-3xl">{{ $title }}</h1>
                        <p class="text-3xl font-bold">{{ $price }}</p>
                        <p class="text-xs text-muted">Seller's asking price</p>
                    </div>
                    <dl class="grid grid-cols-2 gap-4 border-t border-line pt-5 sm:grid-cols-4">
                        @foreach(['mileage' => ['Mileage', number_format($listing->mileage).' km'], 'transmission' => ['Transmission', \Illuminate\Support\Str::headline($listing->transmission->value)], 'fuel' => ['Fuel', \Illuminate\Support\Str::headline($listing->fuel_type->value)], 'location' => ['County', \Illuminate\Support\Str::headline($listing->region->value)]] as $icon => [$label, $value])
                            <div class="flex min-w-0 flex-col gap-1">
                                <dt class="flex items-center gap-2 text-xs text-muted"><x-listing-fact-icon :name="$icon" />{{ $label }}</dt>
                                <dd class="break-words text-sm font-semibold">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
                <section class="market-card flex flex-col gap-4 p-5 sm:p-7" x-data="{ expanded: false }" aria-labelledby="description-heading">
                    <h2 id="description-heading" class="text-xl font-bold">Seller’s description</h2>
                    <p id="seller-description" class="whitespace-pre-wrap break-words text-sm leading-7" x-bind:class="{ 'max-h-40 overflow-hidden [mask-image:linear-gradient(black_65%,transparent)]': !expanded }">{{ $listing->description }}</p>
                    <x-secondary-button x-cloak class="self-start" x-on:click="expanded = !expanded" x-bind:aria-expanded="expanded" aria-controls="seller-description" x-text="expanded ? 'Read less' : 'Read more'">Read more</x-secondary-button>
                </section>
                <section class="market-card flex flex-col gap-5 p-5 sm:p-7" x-data="{ expanded: false }" aria-labelledby="specifications-heading">
                    <h2 id="specifications-heading" class="text-xl font-bold">Specifications</h2>
                    <dl id="vehicle-specifications" class="grid grid-cols-2 gap-x-5 gap-y-5">
                        @foreach($specifications as $label => $value)
                            <div @if($loop->index >= 6) x-show="expanded" x-cloak @endif class="min-w-0 border-b border-line pb-3">
                                <dt class="text-xs text-muted">{{ $label }}</dt><dd class="mt-1 break-words text-sm font-semibold">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    <x-secondary-button x-cloak class="self-start" x-on:click="expanded = !expanded" x-bind:aria-expanded="expanded" aria-controls="vehicle-specifications" x-text="expanded ? 'Hide' : 'Show all'">Show all</x-secondary-button>
                </section>
                <section class="flex flex-col gap-4 rounded-3xl border border-ink bg-paper p-5 sm:p-7" aria-labelledby="seller-details-heading">
                    <h2 id="seller-details-heading" class="text-lg font-bold">Details supplied by the seller</h2>
                    <p class="text-sm text-muted">These details are the seller's description of the vehicle. This website has not verified the vehicle or its history.</p>
                    @if($listing->vin)
                        <div class="flex flex-col items-start gap-3" x-data="{ copyStatus: '' }">
                            <p class="text-xs font-semibold text-muted">VIN</p>
                            <div class="flex max-w-full flex-wrap items-center gap-3">
                                <code x-ref="vin" class="max-w-full select-all break-all rounded-full border border-line bg-canvas px-4 py-2 text-sm font-semibold">{{ $listing->vin }}</code>
                                <x-secondary-button x-cloak x-on:click="
                                    if (navigator.clipboard &amp;&amp; window.isSecureContext) {
                                        navigator.clipboard.writeText($refs.vin.textContent.trim()).then(() => copyStatus = 'VIN copied.').catch(() => copyStatus = 'Copy unavailable. Select the VIN to copy it.');
                                    } else {
                                        const range = document.createRange(); range.selectNodeContents($refs.vin);
                                        const selection = window.getSelection(); selection.removeAllRanges(); selection.addRange(range);
                                        copyStatus = 'VIN selected. Use your copy shortcut.';
                                    }
                                ">Copy VIN</x-secondary-button>
                            </div>
                            <p x-cloak x-show="copyStatus" x-text="copyStatus" aria-live="polite" class="text-xs font-semibold"></p>
                        </div>
                    @endif
                </section>
                @include('listings.price-estimate')
                <section class="market-card flex flex-col gap-4 p-5 sm:p-7" aria-labelledby="price-history-heading">
                    <h2 id="price-history-heading" class="text-xl font-bold">Asking-price history</h2>
                    <ul class="flex flex-col gap-3 text-sm">
                        @forelse($listing->priceChanges as $change)
                            <li class="flex flex-wrap justify-between gap-2 border-b border-line pb-3"><time datetime="{{ $change->recorded_at->toIso8601String() }}">{{ $change->recorded_at->timezone('Europe/Vilnius')->format('Y-m-d H:i') }}</time><span class="font-semibold">€{{ number_format($change->price_cents / 100, 2, '.', ' ') }}</span></li>
                        @empty
                            <li>No price history recorded.</li>
                        @endforelse
                    </ul>
                </section>
                <dl class="flex flex-wrap gap-x-6 gap-y-3 px-2 text-xs text-muted">
                    <div><dt>Advert created</dt><dd class="font-semibold text-ink">{{ $listing->created_at->timezone('Europe/Vilnius')->format('Y-m-d') }}</dd></div>
                    <div><dt>Price last changed</dt><dd class="font-semibold text-ink">{{ $listing->price_changed_at?->timezone('Europe/Vilnius')->format('Y-m-d') ?? 'No price changes recorded' }}</dd></div>
                    <div><dt>Saved by</dt><dd class="font-semibold text-ink">{{ $listing->favorited_by_count }} {{ $listing->favorited_by_count === 1 ? 'user' : 'users' }}</dd></div>
                </dl>
            </div>
            <aside class="flex min-w-0 flex-col gap-5 lg:sticky lg:top-6" aria-label="Advert summary and seller">
                <section class="market-card flex flex-col gap-4 p-5 sm:p-6">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="min-w-0 break-words text-lg font-bold">{{ $title }}</h2>
                        <div class="shrink-0"><x-favorite-button :listing="$listing" :saved="$isFavorite" :icon-only="true" /></div>
                    </div>
                    <p class="text-3xl font-bold">{{ $price }}</p>
                    <p class="text-xs text-muted">Seller's asking price</p>
                    <x-secondary-button href="#price-estimate" class="text-center" x-data x-on:click.prevent="$dispatch('open-modal', 'market-comparison')">Compare with the market</x-secondary-button>
                </section>
                <x-listing-seller-card :listing="$listing" />
            </aside>
        </div>
        @if($sellerListings->isNotEmpty())
            <section class="flex flex-col gap-5 border-t border-line pt-6" aria-labelledby="other-adverts-heading">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="other-adverts-heading" class="text-xl font-bold">More from this seller</h2>
                    <a href="{{ route('profile.show', $listing->seller->username) }}" class="market-link text-sm underline">View seller's adverts</a>
                </div>
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach($sellerListings as $sellerListing)
                        <x-listing-card :listing="$sellerListing" :saved="in_array($sellerListing->id, $sellerFavoriteIds)" :compact="true" />
                    @endforeach
                </div>
            </section>
        @endif
    </div>
    <x-modal name="market-comparison" focusable>
        <div class="flex flex-col gap-5 p-5 sm:p-8">
            <div class="flex items-start justify-between gap-4">
                <h2 class="text-xl font-bold">Asking-price comparison</h2>
                <x-secondary-button type="button" x-on:click="$dispatch('close')" aria-label="Close market comparison">Close</x-secondary-button>
            </div>
            <div><p class="text-xs text-muted">This advert's asking price</p><p class="mt-1 text-3xl font-bold">{{ $price }}</p></div>
            @if($estimate['available'])
                @include('listings.price-position', ['summary' => true])
            @elseif($estimate['reason'] === 'damaged_vehicle')
                <p class="text-sm">Estimates are unavailable for adverts marked damaged. Repair needs can substantially change the price.</p>
                <p class="text-xs font-semibold">Asking-price comparison, not a valuation.</p>
            @else
                <p class="text-sm">Not enough comparable adverts yet. At least {{ $estimate['minimum_comparables'] }} are needed before an estimate is shown.</p>
                <p class="text-xs font-semibold">Asking-price comparison, not a valuation.</p>
            @endif
            <a href="#price-estimate" class="market-link self-start underline" x-on:click="$dispatch('close'); $nextTick(() => document.getElementById('price-estimate').focus())">See full comparison details</a>
        </div>
    </x-modal>
</x-app-layout>
