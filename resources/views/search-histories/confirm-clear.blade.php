<x-app-layout>
    <x-slot name="header"><h1 class="text-2xl font-bold">Clear all search history?</h1></x-slot>
    <section class="market-card mx-4 my-8 flex max-w-xl flex-col gap-5 p-6 sm:mx-auto">
        <p class="text-sm text-muted">This removes every entry from your recent searches. Your adverts and favourites will stay unchanged.</p>
        <div class="flex flex-wrap gap-3">
            <x-secondary-button :href="route('search-histories.index')">Cancel</x-secondary-button>
            @include('search-histories.clear-form')
        </div>
    </section>
</x-app-layout>
