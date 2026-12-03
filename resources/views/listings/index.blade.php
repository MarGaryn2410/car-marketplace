<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-gray-800">My listings</h1></x-slot>
    <div class="mx-auto flex max-w-6xl flex-col gap-6 px-4 py-8 sm:px-6">
        <a href="{{ route('listings.create') }}" class="self-start rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Create vehicle advert</a>
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @forelse($listings as $listing)
                @php($cover = $listing->getMedia(\App\Models\Listing::PHOTO_COLLECTION)->sortBy('order_column')->first())
                <article class="flex flex-col gap-3 rounded-lg bg-white p-5 shadow-sm">
                    @if($cover)<img src="{{ $cover->hasGeneratedConversion('preview') ? $cover->getUrl('preview') : $cover->getUrl() }}" alt="{{ $listing->make->name }} {{ $listing->carModel->name }}" class="h-44 w-full rounded object-cover" />@endif
                    <h2 class="text-lg font-semibold">{{ $listing->make->name }} {{ $listing->carModel->name }} · {{ $listing->production_year }}</h2>
                    <p>€{{ number_format($listing->price_cents / 100, 2, '.', ' ') }} · {{ number_format($listing->mileage) }} km</p>
                    <p class="text-sm text-gray-600">{{ \Illuminate\Support\Str::headline($listing->status->value) }}</p>
                    <a href="{{ route('listings.edit', $listing->slug) }}" class="text-sm text-indigo-600 underline">Manage advert</a>
                    <a href="{{ route('listings.show', $listing->slug) }}" class="text-sm text-indigo-600 underline">View advert</a>
                </article>
            @empty<p class="text-gray-600">You have no vehicle adverts yet.</p>@endforelse
        </div>
        {{ $listings->links() }}
    </div>
</x-app-layout>
