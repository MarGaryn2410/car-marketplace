<section id="price-estimate" tabindex="-1" class="market-card scroll-mt-6 p-5 sm:p-7">
    <h2 class="mb-3 text-lg font-semibold">Market asking-price estimate</h2>
    @if($estimate['reason'] === 'damaged_vehicle')
        <p class="text-sm text-muted">Estimates are unavailable for adverts marked damaged. Repair needs can substantially change the price.</p>
    @else
        <form method="GET" action="{{ route('listings.show', $listing->slug) }}#price-estimate" class="mb-4 flex flex-col items-start gap-3">
            <label class="flex items-start gap-2 text-sm text-ink"><input type="checkbox" name="narrow_variants" value="1" @checked($estimate['narrow_variants']) class="mt-1 rounded border-line text-ink focus:ring-ink" /><span>Match fuel and transmission too</span></label>
            <x-secondary-button type="submit">Update comparison</x-secondary-button>
        </form>
        @if($estimate['available'])
            <p class="text-xl font-semibold">€{{ number_format($estimate['median_cents'] / 100, 2, '.', ' ') }}</p>
            <p class="mb-3 text-sm text-muted">Median asking price: the middle price in the comparison.</p>
            <p class="text-sm">Middle 50% range: <span class="font-medium">€{{ number_format($estimate['lower_quartile_cents'] / 100, 2, '.', ' ') }}–€{{ number_format($estimate['upper_quartile_cents'] / 100, 2, '.', ' ') }}</span></p>
            @include('listings.price-position', ['summary' => false])
        @else
            <p class="font-medium">Not enough comparable adverts yet.</p>
            <p class="mt-1 text-sm text-muted">At least {{ $estimate['minimum_comparables'] }} are needed before an estimate is shown.</p>
        @endif
        <dl class="mt-4 flex flex-col gap-2 text-sm">
            <div><dt class="text-muted">Comparable adverts</dt><dd>{{ $estimate['comparable_count'] }}</dd></div>
            <div><dt class="text-muted">Production years</dt><dd>{{ $estimate['year_from'] }}–{{ $estimate['year_to'] }}</dd></div>
            <div><dt class="text-muted">Mileage range</dt><dd>{{ number_format($estimate['mileage_from']) }}–{{ number_format($estimate['mileage_to']) }} km</dd></div>
        </dl>
        @if($estimate['widened'])<p class="mt-3 text-sm text-ink">A wider year/mileage window was used because the initial sample was too small.</p>@endif
        @if($estimate['sample_limited'])<p class="mt-3 text-sm text-muted">The comparison considers the {{ $estimate['maximum_candidates'] }} most recently published or price-updated matching adverts.</p>@endif
        <p class="mt-4 text-xs text-muted">Uses other published adverts on this website for the same make and model, marked as used. {{ $estimate['narrow_variants'] ? 'Fuel and transmission are also matched.' : 'Fuel and transmission may differ.' }} Known VIN duplicates count once. Adverts without a VIN may include repeat vehicles.</p>
        <p class="mt-2 text-xs text-muted">An indication of advertised prices. Actual selling prices, vehicle history, equipment and condition can differ.</p>
    @endif
</section>
