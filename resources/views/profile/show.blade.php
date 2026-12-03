<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-gray-800">Seller profile</h1></x-slot>
    <div class="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-8 sm:px-6">
        <section class="flex flex-col gap-4 rounded-lg bg-white p-6 shadow-sm">
            <div class="flex items-center gap-4">
                <x-user-avatar :user="$user" size="w-16 h-16" />
                <h2 class="text-2xl font-semibold text-gray-900">{{ $user->name }}</h2>
            </div>
            @if($user->hasVerifiedEmail())
                <p class="text-sm text-gray-600">Email address confirmed. Vehicle details and ownership are supplied by the seller.</p>
            @endif
            @if($user->bio)<p class="whitespace-pre-line break-words text-gray-700">{{ $user->bio }}</p>@endif
        </section>
        <h2 class="text-xl font-semibold text-gray-800">Published vehicle adverts</h2>
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @forelse($listings as $listing)
                <x-listing-card :listing="$listing" :saved="in_array($listing->id, $favoriteIds, true)" />
            @empty
                <p class="text-gray-600 sm:col-span-2 lg:col-span-3">This seller has no published vehicle adverts.</p>
            @endforelse
        </div>
        {{ $listings->links() }}
        <a href="{{ route('listings.index') }}" class="self-start text-sm text-indigo-600 underline">Browse all cars</a>
    </div>
</x-app-layout>
