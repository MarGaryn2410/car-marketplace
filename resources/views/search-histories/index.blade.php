<x-app-layout>
    <x-slot name="header"><h1 class="text-2xl font-bold">My searches</h1></x-slot>
    <div class="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-8 sm:px-6 lg:px-8">
        @if($errors->any())
            <ul role="alert" class="rounded-2xl p-4 text-sm">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        @endif
        <div class="flex flex-wrap items-center justify-between gap-4">
            <p class="text-sm text-muted">Your recent filtered searches, newest first. Only you can see this list.</p>
            @if($entries->isNotEmpty())
                <x-secondary-button :href="route('search-histories.confirm-clear')" x-data x-on:click.prevent="$dispatch('open-modal', 'clear-search-history')">Clear all</x-secondary-button>
            @endif
        </div>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse($entries as $entry)
                <x-search-history-card :entry="$entry" />
            @empty
                <section class="market-card flex flex-col items-start gap-4 p-6 md:col-span-2 xl:col-span-3">
                    <h2 class="text-lg font-bold">No recent searches yet.</h2>
                    <p class="text-sm text-muted">Search the catalogue while signed in and your filtered searches will appear here.</p>
                    <x-primary-button :href="route('listings.index')">Browse cars</x-primary-button>
                </section>
            @endforelse
        </div>
        <section aria-labelledby="search-history-privacy" class="market-card flex flex-col gap-3 p-6">
            <h2 id="search-history-privacy" class="text-lg font-bold">Your search privacy</h2>
            <p class="text-sm text-muted">While signed in, filtered searches on the first catalogue page are recorded so you can find them again. Guest searches are not recorded.</p>
            <p class="text-sm text-muted">We store your account reference, validated filters (including any search text), a matching hash and search timestamps. The hash recognises identical searches; it does not encrypt or hide the filters. Search history does not store your IP address or other request data.</p>
            <p class="text-sm text-muted">We keep up to {{ max(1, (int) config('marketplace.search_history.limit', 15)) }} recent distinct searches. Repeating a search updates its last-used time. Older entries are removed when this limit is exceeded; there is no time-based expiry.</p>
            <p class="text-sm text-muted">Only you can access this list through the site. Delete individual entries or use Clear all to remove them. Completing account deletion also removes your search history. Searching again while signed in can create a new entry.</p>
        </section>
    </div>
    @if($entries->isNotEmpty())
        <x-modal name="clear-search-history" focusable>
            <div class="flex flex-col gap-5 p-6">
                <h2 class="text-xl font-bold">Clear all search history?</h2>
                <p class="text-sm text-muted">This removes every entry from your recent searches. Your adverts and favourites will stay unchanged.</p>
                <div class="flex flex-wrap gap-3">
                    <x-secondary-button x-on:click="$dispatch('close')">Cancel</x-secondary-button>
                    @include('search-histories.clear-form')
                </div>
            </div>
        </x-modal>
    @endif
</x-app-layout>
