@php
    $position = $estimate['price_position'];
    $difference = $position['difference_cents'];
    $tenths = $position['percentage_tenths'];
    $differenceText = ($difference > 0 ? '+' : ($difference < 0 ? '-' : '')).'€'.number_format(intdiv(abs($difference), 100), 0, '.', ' ').'.'.str_pad((string) (abs($difference) % 100), 2, '0', STR_PAD_LEFT);
    $percentageText = ($tenths > 0 ? '+' : ($tenths < 0 ? '-' : '')).intdiv(abs($tenths), 10).'.'.(abs($tenths) % 10).'%';
    $positionText = match ($position['state']) {
        'below' => 'Below the middle range (below the lower quartile).',
        'above' => 'Above the middle range (above the upper quartile).',
        default => 'Within the middle range, around the median.',
    };
    $headline = match ($position['state']) {
        'below' => "Below the market's middle range",
        'above' => "Above the market's middle range",
        default => 'Within the middle range, around the median',
    };
@endphp
<div class="flex flex-col gap-3 border-t border-line pt-4" data-price-position="{{ $position['state'] }}">
    @if($summary ?? false)
        <h3 class="text-xl font-bold">{{ $headline }}</h3>
    @else
        <h3 class="text-sm font-semibold">This advert's asking price</h3>
    @endif
    <p class="font-semibold">{{ $differenceText }} / {{ $percentageText }} <span class="text-sm font-normal text-muted">compared with the median</span></p>
    <p class="text-sm">{{ $positionText }}</p>
    <div role="img" aria-label="{{ $positionText }} {{ $differenceText }} / {{ $percentageText }} compared with the median." class="relative h-8">
        <div class="absolute inset-x-0 top-3 h-2 rounded-full bg-line"></div>
        <div class="absolute top-3 h-2 rounded-full bg-muted" style="left: {{ $position['lower_percent'] }}%; width: {{ max(1, $position['upper_percent'] - $position['lower_percent']) }}%"></div>
        <span class="absolute top-1 h-6 w-0.5 bg-ink" style="left: {{ $position['median_percent'] }}%" aria-hidden="true"></span>
        <span class="absolute top-2 h-4 w-4 -translate-x-1/2 rounded-full border-2 border-paper bg-ink" style="left: {{ $position['asking_percent'] }}%" aria-hidden="true"></span>
    </div>
    <dl class="grid grid-cols-2 gap-4 text-sm">
        <div><dt class="text-xs text-muted">Lower quartile</dt><dd class="font-semibold">€{{ number_format($estimate['lower_quartile_cents'] / 100, 2, '.', ' ') }}</dd></div>
        <div class="text-right"><dt class="text-xs text-muted">Upper quartile</dt><dd class="font-semibold">€{{ number_format($estimate['upper_quartile_cents'] / 100, 2, '.', ' ') }}</dd></div>
    </dl>
    <p class="text-xs text-muted">Shaded band: middle 50% range. Line: median. Dot: this advert. The scale adjusts to include this advert's price.</p>
    <p class="text-sm text-muted">Equipment, condition and history can explain differences between asking prices.</p>
    <p class="text-xs font-semibold">Asking-price comparison, not a valuation.</p>
</div>
