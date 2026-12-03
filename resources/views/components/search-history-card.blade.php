@props(['entry'])
<article data-search-history-id="{{ $entry['history']->id }}" {{ $attributes->merge(['class' => 'market-card flex min-w-0 flex-col gap-3 p-4']) }}>
    <h2 class="break-words text-sm font-semibold">{{ $entry['summary'] }}</h2>
    <p class="text-xs text-muted">Last used <time datetime="{{ $entry['history']->last_searched_at->toIso8601String() }}">{{ $entry['history']->last_searched_at->timezone('Europe/Vilnius')->format('Y-m-d H:i') }}</time> (Lithuanian time)</p>
    @if($entry['has_unavailable_references'])
        <p class="border-l-2 border-ink pl-3 text-xs font-semibold">Unavailable makes or models are omitted when searching again. Remaining filters may show more adverts.</p>
    @endif
    <div class="mt-auto flex flex-wrap items-center gap-2">
        <x-primary-button :href="route('search-histories.rerun', $entry['history'])">Search again</x-primary-button>
        <form method="POST" action="{{ route('search-histories.destroy', $entry['history']) }}">
            @csrf
            @method('DELETE')
            <x-secondary-button type="submit" :aria-label="'Delete search: '.$entry['summary']">Delete</x-secondary-button>
        </form>
    </div>
</article>
