<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-gray-800">My favourites</h1></x-slot>
    <div class="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-8 sm:px-6">
        <p class="text-sm text-gray-600">Save adverts to find them again while comparing cars.</p>
        @if($unavailableCount > 0)
            <p class="rounded-md bg-amber-50 p-4 text-sm text-amber-900">{{ $unavailableCount }} saved adverts are currently unavailable. They will reappear here if published again.</p>
        @endif
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @forelse($listings as $listing)
                <x-listing-card :listing="$listing" :saved="true" />
            @empty<p class="text-gray-600 sm:col-span-2 lg:col-span-3">You have no published adverts in your favourites.</p>@endforelse
        </div>
        {{ $listings->links() }}
        <a href="{{ route('listings.index') }}" class="self-start text-sm text-indigo-600 underline">Browse cars</a>
    </div>
</x-app-layout>
