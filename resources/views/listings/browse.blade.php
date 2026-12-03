<x-app-layout>
    <x-slot name="header"><h1 class="text-2xl font-bold tracking-tight">Used cars in Lithuania</h1></x-slot>
    @php
        $sortOptions = ['newest' => 'Newest first', 'price_asc' => 'Lowest price', 'price_desc' => 'Highest price', 'mileage_asc' => 'Lowest mileage'];
        $chipLabels = [
            'q' => 'Search', 'make_id' => 'Make',
            'min_year' => 'Year from', 'max_year' => 'Year to',
            'min_price' => 'Price from (€)', 'max_price' => 'Price to (€)',
            'min_mileage' => 'Mileage from (km)', 'max_mileage' => 'Mileage to (km)',
            'fuel_type' => 'Fuel', 'transmission' => 'Transmission', 'region' => 'County',
        ];
    @endphp
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8"
        x-data="{
            filtersOpen: false,
            openFilters() { this.filtersOpen = true; this.$nextTick(() => this.$refs.filterClose.focus()); },
            closeFilters() { if (!this.filtersOpen) return; this.filtersOpen = false; if (window.innerWidth &lt; 1024) this.$refs.filterToggle.focus(); },
            trapFilters(event) {
                if (!this.filtersOpen || window.innerWidth >= 1024) return;
                let elements = [...this.$refs.filterPanel.querySelectorAll('a,button,input,select,textarea,[tabindex]')].filter(el => !el.disabled &amp;&amp; el.getClientRects().length);
                let first = elements[0], last = elements[elements.length - 1];
                if (event.shiftKey &amp;&amp; document.activeElement === first) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey &amp;&amp; document.activeElement === last) { event.preventDefault(); first.focus(); }
            }
        }"
        x-init="$watch('filtersOpen', value => document.body.classList.toggle('overflow-hidden', value))"
        @keydown.escape.window="closeFilters()"
        @resize.window.debounce="if (window.innerWidth >= 1024) closeFilters()">
        @if($errors->any())<ul role="alert" class="mb-5 rounded-xl p-4 text-sm">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
        <div class="grid items-start gap-7 lg:grid-cols-[17rem_minmax(0,1fr)]">
            <div x-cloak x-show="filtersOpen" @click="closeFilters()" class="fixed inset-0 z-50 bg-black/50 lg:hidden" aria-hidden="true"></div>
            <aside id="catalogue-filters" x-ref="filterPanel" :role="filtersOpen ? 'dialog' : null" :aria-modal="filtersOpen ? 'true' : null" aria-labelledby="filter-heading"
                @keydown.tab="trapFilters($event)"
                :class="{ 'fixed inset-y-0 left-0 z-[60] w-[min(90vw,22rem)] overflow-y-auto': filtersOpen, 'hidden lg:block': !filtersOpen }"
                class="border-r border-line bg-paper p-5 lg:static lg:z-auto lg:block lg:w-auto lg:rounded-2xl lg:border lg:p-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="filter-heading" class="text-lg font-bold">Filter adverts</h2>
                    <button x-cloak type="button" x-ref="filterClose" @click="closeFilters()" class="flex h-11 w-11 items-center justify-center rounded-full border border-line lg:hidden" aria-label="Close filters"><span aria-hidden="true">×</span></button>
                </div>
                <form id="catalogue-filter-form" method="GET" action="{{ route('listings.index') }}">
                    <x-filter-section title="Make and model">
                        <x-make-model-picker id="make_id" :options="$selectorMakes" :makes="$selectorMakeReferences" :car-models="$selectorModelReferences" :selected-make="$filters['make_id'] ?? null" :selected-models="$filters['car_model_ids'] ?? []" :filters="$filters" input-id="make_id" :inline="true" />
                    </x-filter-section>
                    @foreach([
                        'Asking price (€)' => ['min_price', 'max_price', 0, 10000000],
                        'Production year' => ['min_year', 'max_year', 1900, now()->year],
                        'Mileage (km)' => ['min_mileage', 'max_mileage', 0, 4294967295],
                    ] as $title => [$from, $to, $minimum, $maximum])
                        <x-filter-section :title="$title">
                            <div class="grid grid-cols-2 gap-2">
                                @foreach([$from => 'From', $to => 'To'] as $name => $label)
                                    <div><x-input-label :for="$name" :value="$label" /><x-text-input :id="$name" :name="$name" type="number" :min="$minimum" :max="$maximum" step="1" :value="$filters[$name] ?? ''" class="mt-1 w-full min-w-0" /></div>
                                @endforeach
                            </div>
                        </x-filter-section>
                    @endforeach
                    @foreach(['fuel_type' => ['Fuel', $fuelTypes], 'transmission' => ['Transmission', $transmissions]] as $name => [$title, $options])
                        <x-filter-section :title="$title">
                            <fieldset x-data="{ selected: @js($filters[$name] ?? '') }" class="flex flex-wrap gap-2">
                                <legend class="sr-only">{{ $title }}</legend>
                                <label class="cursor-pointer"><input type="radio" name="{{ $name }}" value="" x-model="selected" class="peer sr-only" @checked(!isset($filters[$name])) /><span class="inline-flex min-h-10 items-center rounded-full border border-line bg-paper px-3 text-sm peer-checked:border-ink peer-checked:bg-ink peer-checked:text-paper peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-ink">Any</span></label>
                                @foreach($options as $option)
                                    <label class="cursor-pointer"><input type="radio" name="{{ $name }}" value="{{ $option->value }}" x-model="selected" class="peer sr-only" @checked(($filters[$name] ?? '') === $option->value) /><span class="inline-flex min-h-10 items-center rounded-full border border-line bg-paper px-3 text-sm peer-checked:border-ink peer-checked:bg-ink peer-checked:text-paper peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-ink">{{ \Illuminate\Support\Str::headline($option->value) }}</span></label>
                                @endforeach
                            </fieldset>
                        </x-filter-section>
                    @endforeach
                    <x-filter-section title="Location">
                        <x-input-label for="region" value="County" />
                        <select id="region" name="region" class="market-input w-full"><option value="">All counties</option>@foreach($regions as $region)<option value="{{ $region->value }}" @selected(($filters['region'] ?? '') === $region->value)>{{ \Illuminate\Support\Str::headline($region->value) }}</option>@endforeach</select>
                    </x-filter-section>
                    <div class="sticky bottom-0 flex flex-col gap-3 bg-paper pt-5">
                        <x-primary-button>Apply filters</x-primary-button>
                        <a href="{{ route('listings.index') }}" class="text-center text-sm font-semibold underline underline-offset-4">Clear all</a>
                    </div>
                </form>
            </aside>
            <section class="flex min-w-0 flex-col gap-5" aria-labelledby="catalogue-results-heading">
                @auth
                    <details open class="rounded-2xl border border-line bg-paper p-4">
                        <summary class="cursor-pointer text-sm font-bold">Recent searches</summary>
                        <div class="mt-4 flex flex-col gap-4">
                            <a href="{{ route('search-histories.index') }}" class="market-link self-start underline">Manage my searches</a>
                            @if($recentSearchUnavailable)
                                <p class="text-sm text-muted">Recent searches are temporarily unavailable.</p>
                            @else
                                <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                                    @forelse($recentSearchEntries as $entry)
                                        <x-search-history-card :entry="$entry" />
                                    @empty
                                        <p class="text-sm text-muted">Your filtered searches will appear here.</p>
                                    @endforelse
                                </div>
                            @endif
                        </div>
                    </details>
                @endauth
                <div class="flex flex-col gap-3 sm:flex-row">
                    <div class="flex flex-1 gap-2">
                        <x-input-label for="q" value="Search make, model or description" class="sr-only" />
                        <x-text-input id="q" name="q" form="catalogue-filter-form" :value="$filters['q'] ?? ''" maxlength="100" placeholder="Search make, model or description" class="w-full min-w-0" />
                        <x-primary-button form="catalogue-filter-form">Search</x-primary-button>
                    </div>
                    <button x-cloak type="button" x-ref="filterToggle" @click="openFilters()" :aria-expanded="filtersOpen.toString()" aria-controls="catalogue-filters" class="market-button-secondary lg:hidden">Filters</button>
                </div>
                <nav aria-label="Active filters" class="flex flex-wrap items-center gap-2">
                    @foreach($chipLabels as $key => $label)
                        @if(isset($filters[$key]))
                            @php
                                $value = match ($key) {
                                    'make_id' => $makes->firstWhere('id', $filters[$key])?->name ?? $filters[$key],
                                    'fuel_type', 'transmission', 'region' => \Illuminate\Support\Str::headline($filters[$key]),
                                    default => $filters[$key],
                                };
                                $remaining = \Illuminate\Support\Arr::except($filters, [$key, 'page']);
                                if ($key === 'make_id') { unset($remaining['car_model_ids']); }
                            @endphp
                            <x-active-filter-chip :href="route('listings.index', $remaining)" :label="$label" :value="$value" />
                        @endif
                    @endforeach
                    @foreach(($filters['car_model_ids'] ?? []) as $selectedModelId)
                        @php
                            $modelName = $carModels->firstWhere('id', $selectedModelId)?->name ?? 'Model #'.$selectedModelId;
                            $remaining = \Illuminate\Support\Arr::except($filters, ['page']);
                            $remaining['car_model_ids'] = array_values(array_filter($filters['car_model_ids'], fn (int $id): bool => $id !== $selectedModelId));
                            if ($remaining['car_model_ids'] === []) { unset($remaining['car_model_ids']); }
                        @endphp
                        <x-active-filter-chip :href="route('listings.index', $remaining)" label="Model" :value="$modelName" />
                    @endforeach
                    <a href="{{ route('listings.index') }}" class="ml-1 text-sm font-semibold underline underline-offset-4">Clear all</a>
                </nav>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="catalogue-results-heading" class="text-sm font-semibold">{{ number_format($listings->total()) }} adverts found</h2>
                    <div class="flex flex-wrap items-center gap-4">
                        <a href="#catalogue-filters" @click.prevent="if (window.innerWidth < 1024) { openFilters(); } else { $refs.filterPanel.scrollIntoView({ block: 'start' }); document.getElementById('make_id-trigger').focus(); }" class="market-link underline">Advanced search</a>
                        <details class="relative" @click.outside="$el.open = false" @keydown.escape.stop="$el.open = false; $el.querySelector('summary').focus()">
                            <summary class="cursor-pointer rounded-full border border-line bg-paper px-4 py-2 text-sm font-semibold">Sort: {{ $sortOptions[$filters['sort'] ?? 'newest'] }}</summary>
                            <fieldset class="absolute right-0 z-20 mt-2 flex w-56 flex-col gap-2 rounded-2xl border border-line bg-paper p-4 shadow-lg">
                                <legend class="sr-only">Sort adverts</legend>
                                @foreach($sortOptions as $value => $label)
                                    <label class="flex min-h-10 cursor-pointer items-center gap-3 text-sm"><input type="radio" name="sort" form="catalogue-filter-form" value="{{ $value }}" @checked(($filters['sort'] ?? 'newest') === $value) />{{ $label }}</label>
                                @endforeach
                                <x-secondary-button type="submit" form="catalogue-filter-form">Apply sort</x-secondary-button>
                            </fieldset>
                        </details>
                    </div>
                </div>
                <div class="flex flex-col gap-5">
                    @forelse($listings as $listing)
                        <x-listing-card :listing="$listing" :saved="in_array($listing->id, $favoriteIds, true)" horizontal />
                    @empty
                        <div class="market-card p-6"><p class="font-semibold">No adverts match these filters.</p><p class="mt-2 text-sm text-muted">Try a wider year, mileage or price range.</p></div>
                    @endforelse
                </div>
                {{ $listings->links() }}
            </section>
        </div>
    </div>
</x-app-layout>
