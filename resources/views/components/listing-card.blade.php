@props(['listing', 'saved' => false, 'compact' => false, 'horizontal' => false])
@php($cover = $listing->getMedia(\App\Models\Listing::PHOTO_COLLECTION)->sortBy('order_column')->first())
<article @class(['market-card relative overflow-hidden', 'grid sm:grid-cols-[minmax(12rem,32%)_minmax(0,1fr)]' => $horizontal, 'flex flex-col gap-3 p-4' => !$horizontal && $compact, 'flex flex-col gap-3 p-5' => !$horizontal && !$compact])>
    <a href="{{ route('listings.show', $listing->slug) }}" @class(['block overflow-hidden', 'relative aspect-[4/3] bg-canvas sm:aspect-auto sm:min-h-64' => $horizontal]) aria-label="View {{ $listing->make->name }} {{ $listing->carModel->name }} {{ $listing->production_year }}">
        @if($cover)
            <img src="{{ $cover->hasGeneratedConversion('preview') ? $cover->getUrl('preview') : $cover->getUrl() }}" alt="{{ $listing->make->name }} {{ $listing->carModel->name }}" loading="lazy" @class(['w-full object-cover', 'absolute inset-0 h-full' => $horizontal, 'h-40 rounded-xl' => !$horizontal && $compact, 'h-48 rounded-xl' => !$horizontal && !$compact]) />
        @else
            <div class="flex h-full min-h-40 items-center justify-center bg-canvas px-4 text-sm text-muted">No photo supplied</div>
        @endif
    </a>
    <div @class(['flex min-w-0 flex-col gap-3', 'p-5 sm:pr-16' => $horizontal])>
        <a href="{{ route('listings.show', $listing->slug) }}" class="rounded">
            <h2 class="text-lg font-bold text-ink">{{ $listing->make->name }} {{ $listing->carModel->name }} @if($horizontal){{ $listing->production_year }}@endif</h2>
        </a>
        <p class="text-2xl font-bold text-ink">€{{ number_format($listing->price_cents / 100, 2, '.', ' ') }}</p>
        @if($horizontal)
            <dl class="grid grid-cols-1 gap-x-5 gap-y-3 text-sm min-[380px]:grid-cols-2">
                <div><dt class="text-xs text-muted">Mileage</dt><dd class="font-medium">{{ number_format($listing->mileage) }} km</dd></div>
                <div><dt class="text-xs text-muted">Transmission</dt><dd class="font-medium">{{ \Illuminate\Support\Str::headline($listing->transmission->value) }}</dd></div>
                <div>
                    <dt class="text-xs text-muted">Fuel / engine</dt>
                    <dd class="font-medium">
                        {{ \Illuminate\Support\Str::headline($listing->fuel_type->value) }}
                        @if($listing->engine_capacity_cc)
                            · {{ $listing->engineCapacityLitres() }} L
                        @endif
                    </dd>
                </div>
                <div><dt class="text-xs text-muted">County</dt><dd class="font-medium">{{ \Illuminate\Support\Str::headline($listing->region->value) }}</dd></div>
            </dl>
            <p class="truncate text-sm text-muted">{{ $listing->description }}</p>
            @if($listing->published_at)
                @php($publishedDays = max(0, (int) $listing->published_at->diffInDays(now())))
                <p class="text-xs text-muted">Published {{ $publishedDays }} {{ $publishedDays === 1 ? 'day' : 'days' }} ago</p>
            @endif
        @else
            <p class="text-sm text-muted">{{ $listing->production_year }} · {{ number_format($listing->mileage) }} km · {{ \Illuminate\Support\Str::headline($listing->fuel_type->value) }}</p>
            <p class="text-sm text-muted">{{ \Illuminate\Support\Str::headline($listing->region->value) }} county</p>
        @endif
    </div>
    <div @class(['absolute right-3 top-3' => $horizontal])><x-favorite-button :listing="$listing" :saved="$saved" :icon-only="$horizontal" /></div>
</article>
