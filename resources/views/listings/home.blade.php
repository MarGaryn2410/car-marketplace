<x-app-layout>
    @php
        $homeValue = function (string $name): string {
            $value = old($name);
            return is_scalar($value) ? (string) $value : '';
        };
    @endphp
    <section class="border-b border-line bg-canvas" aria-labelledby="home-search-heading">
        <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 sm:py-12 lg:px-8">
            <form method="GET" action="{{ route('listings.index') }}" class="market-card flex flex-col gap-6 p-5 sm:p-7" aria-label="Find a car">
                <div class="flex flex-col gap-2">
                    <p class="text-xs font-semibold uppercase tracking-widest text-muted">Passenger cars in Lithuania</p>
                    <h1 id="home-search-heading" class="text-2xl font-bold tracking-tight sm:text-3xl">Find a car. Compare asking prices.</h1>
                    <p class="text-sm leading-6 text-muted">Search adverts and compare seller-provided details in one place.</p>
                </div>
                @if($errors->any())<ul role="alert" class="rounded-xl p-4 text-sm">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
                <div class="grid grid-cols-1 items-start gap-5 md:grid-cols-2 lg:grid-cols-4">
                    <x-make-model-picker :options="$selectorMakes" :makes="$makes->where('is_active', true)" :car-models="$carModels->where('is_active', true)->whereIn('make_id', $makes->where('is_active', true)->modelKeys())" :selected-make="$homeValue('make_id')" :selected-models="old('car_model_ids', [])" input-id="home-make" />
                    @foreach([
                        'year' => ['Production year', 1900, now()->year, ['min_year' => ['From year', 'From'], 'max_year' => ['To year', 'To']]],
                        'price' => ['Asking price (€)', 0, 10000000, ['min_price' => ['From price (€)', 'From'], 'max_price' => ['To price (€)', 'To']]],
                    ] as $range => [$label, $minimum, $maximum, $bounds])
                        <fieldset id="home-{{ $range }}-range" class="min-w-0">
                            <legend class="mb-1 text-xs font-semibold text-muted">{{ $label }}</legend>
                            <div class="grid h-11 grid-cols-2 divide-x divide-line rounded-xl border border-line bg-paper focus-within:border-ink focus-within:ring-1 focus-within:ring-ink">
                                @foreach($bounds as $name => [$inputLabel, $placeholder])
                                    <div class="min-w-0">
                                        <x-input-label :for="'home-'.$name" :value="$inputLabel" class="sr-only" />
                                        <x-text-input :id="'home-'.$name" :name="$name" type="number" :min="$minimum" :max="$maximum" step="1" :value="$homeValue($name)" :placeholder="$placeholder" class="h-full w-full min-w-0 !border-0 !bg-transparent focus:!ring-0" />
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                    <div class="min-w-0">
                        <x-input-label for="home-region" value="County" />
                        <select id="home-region" name="region" class="market-input mt-1 h-11 w-full">
                            <option value="">All counties</option>
                            @foreach($regions as $region)<option value="{{ $region->value }}" @selected(old('region') === $region->value)>{{ \Illuminate\Support\Str::headline($region->value) }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    @foreach(['fuel_type' => ['Fuel', $fuelTypes], 'transmission' => ['Transmission', $transmissions]] as $name => [$label, $options])
                        <div class="min-w-0">
                            <x-input-label :for="'home-'.$name" :value="$label" />
                            <select id="home-{{ $name }}" name="{{ $name }}" class="market-input mt-1 h-11 w-full">
                                <option value="">Any</option>
                                @foreach($options as $option)<option value="{{ $option->value }}" @selected(old($name) === $option->value)>{{ \Illuminate\Support\Str::headline($option->value) }}</option>@endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
                <div class="flex flex-col gap-3 border-t border-line pt-5 sm:flex-row">
                    <x-primary-button>Search</x-primary-button>
                    <x-secondary-button :href="route('listings.index')">Advanced search</x-secondary-button>
                </div>
            </form>
            <nav aria-label="Quick filters" class="mt-5 flex flex-wrap gap-2">
                @foreach([
                    'Electric cars' => ['fuel_type' => 'electric'],
                    'Manual gearbox' => ['transmission' => 'manual'],
                    'Up to 50 000 km' => ['max_mileage' => 50000],
                ] as $label => $query)
                    <a href="{{ route('listings.index', $query) }}" class="rounded-full border border-line bg-paper px-4 py-2 text-sm font-medium hover:border-ink">{{ $label }}</a>
                @endforeach
            </nav>
        </div>
    </section>
    <div class="mx-auto flex max-w-7xl flex-col gap-10 px-4 py-10 sm:px-6 lg:px-8">
        <section aria-labelledby="home-makes-heading" class="flex flex-col gap-4">
            <div><h2 id="home-makes-heading" class="text-xl font-bold">Browse by make</h2><p class="mt-1 text-sm text-muted">Published adverts, counted across the marketplace.</p></div>
            <div class="flex flex-wrap gap-2">
                @forelse($makes->sortByDesc(fn ($make) => (int) $makeCounts->get($make->id, 0))->take(8) as $make)
                    <a href="{{ route('listings.index', ['make_id' => $make->id]) }}" class="flex items-center gap-3 rounded-full border border-line bg-paper px-4 py-2.5 text-sm hover:border-ink"><span class="font-semibold">{{ $make->name }}</span><span class="text-muted">{{ number_format((int) $makeCounts->get($make->id, 0)) }}</span></a>
                @empty<p class="text-sm text-muted">Vehicle makes will appear here when reference data is available.</p>@endforelse
                <a href="{{ route('listings.index') }}#make_id" class="rounded-full border border-ink bg-paper px-4 py-2.5 text-sm font-semibold">See all makes <span aria-hidden="true">→</span></a>
            </div>
        </section>
        <section aria-labelledby="home-regions-heading" class="flex flex-col gap-4">
            <h2 id="home-regions-heading" class="text-xl font-bold">Search closer to home</h2>
            <div class="market-card grid grid-cols-1 gap-x-6 gap-y-1 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-5">
                @foreach($regions as $region)
                    <a href="{{ route('listings.index', ['region' => $region->value]) }}" class="flex min-h-11 items-center justify-between gap-3 rounded-lg px-2 text-sm hover:bg-canvas"><span class="font-medium">{{ \Illuminate\Support\Str::headline($region->value) }}</span><span class="text-muted">{{ number_format((int) $regionCounts->get($region->value, 0)) }}</span></a>
                @endforeach
            </div>
        </section>
        <section aria-labelledby="home-latest-heading" class="flex flex-col gap-5">
            <div class="flex flex-wrap items-center justify-between gap-3"><h2 id="home-latest-heading" class="text-xl font-bold">Latest published adverts</h2><a href="{{ route('listings.index') }}" class="market-link underline">View all {{ number_format($listings->total()) }} adverts</a></div>
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
                @forelse($listings as $listing)
                    <x-listing-card :listing="$listing" :saved="in_array($listing->id, $favoriteIds, true)" compact />
                @empty
                    <div class="market-card flex flex-col items-start gap-3 p-6 sm:col-span-2 xl:col-span-4"><p class="font-semibold">No published vehicle adverts yet.</p><p class="text-sm text-muted">When sellers publish their adverts, the latest cars will appear here.</p>
                        @if (auth()->guest() || auth()->user()->can('sell', \App\Models\Listing::class))
                            <x-secondary-button :href="route('listings.create')">Sell your car</x-secondary-button>
                        @endif
                    </div>
                @endforelse
            </div>
        </section>
    </div>
</x-app-layout>
