<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-gray-800">Edit vehicle advert</h1></x-slot>
    <div class="mx-auto flex max-w-4xl flex-col gap-8 px-4 py-8 sm:px-6">
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <p class="mb-6 text-sm text-gray-600">Status: {{ \Illuminate\Support\Str::headline($listing->status->value) }}</p>
            <div class="mb-6 flex flex-wrap items-center gap-4">
                <a href="{{ route('listings.show', $listing->slug) }}" class="text-sm text-indigo-600 underline">{{ $listing->status === \App\Enums\ListingStatus::Published ? 'View advert' : 'Preview advert' }}</a>
                <a href="#vehicle-photos" class="market-link underline">Manage photos</a>
                @can('publish', $listing)
                    <form method="POST" action="{{ route('listings.publish', $listing->slug) }}">@csrf<x-primary-button>Publish advert</x-primary-button></form>
                @endcan
                @can('withdraw', $listing)
                    <form method="POST" action="{{ route('listings.withdraw', $listing->slug) }}">@csrf @method('DELETE')<x-secondary-button type="submit">Withdraw advert</x-secondary-button></form>
                @endcan
                @can('markAsSold', $listing)
                    <form method="POST" action="{{ route('listings.sold', $listing->slug) }}" x-data @submit="if (!confirm('Mark this vehicle as sold? This advert cannot be published again.')) $event.preventDefault()">
                        @csrf
                        <x-secondary-button type="submit">Mark as sold</x-secondary-button>
                    </form>
                @endcan
            </div>
            @if($listing->status === \App\Enums\ListingStatus::Sold)
                <p class="mb-6 text-sm text-gray-600">You marked this vehicle as sold. The advert is no longer public and cannot be published again. Your photos and asking-price history are retained; no confirmed sale price has been recorded.</p>
            @endif
            @include('listings.form')
        </section>
        <section id="vehicle-photos" tabindex="-1" aria-labelledby="vehicle-photos-heading" class="flex scroll-mt-6 flex-col gap-5 rounded-lg bg-white p-6 shadow-sm">
            <h2 id="vehicle-photos-heading" class="text-lg font-semibold">Vehicle photos</h2>
            <p class="text-sm text-gray-600">Up to 12 photos, 5 MB each. JPEG, PNG and WebP accepted. The first photo is the cover.</p>
            @php($photos = $listing->getMedia(\App\Models\Listing::PHOTO_COLLECTION)->sortBy('order_column'))
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach($photos as $photo)
                    <div class="flex flex-col gap-3 rounded-md border border-gray-200 p-3">
                        <img src="{{ $photo->hasGeneratedConversion('preview') ? $photo->getUrl('preview') : $photo->getUrl() }}" alt="Vehicle photo {{ $loop->iteration }}" class="h-36 w-full rounded object-cover" />
                        @if($loop->first)<span class="text-sm font-semibold">Cover photo</span>@else
                            <form method="POST" action="{{ route('listings.photos.cover', [$listing->slug, $photo->id]) }}">@csrf @method('PUT')<button class="text-sm text-indigo-600 underline">Use as cover</button></form>
                        @endif
                        <form method="POST" action="{{ route('listings.photos.destroy', [$listing->slug, $photo->id]) }}">@csrf @method('DELETE')<button class="text-sm text-red-600 underline">Remove photo</button></form>
                    </div>
                @endforeach
            </div>
            @if($photos->count() < \App\Models\Listing::MAX_PHOTOS)
                <form method="POST" enctype="multipart/form-data" action="{{ route('listings.photos.store', $listing->slug) }}" class="flex flex-col items-start gap-3">
                    @csrf
                    <x-input-label for="photos" value="Add photos" />
                    <input id="photos" name="photos[]" type="file" multiple required accept="image/jpeg,image/png,image/webp" class="block max-w-full text-sm" />
                    <x-input-error :messages="$errors->get('photos')" />
                    <x-primary-button>Upload photos</x-primary-button>
                </form>
            @endif
        </section>
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h2 class="mb-4 text-lg font-semibold">Asking-price history</h2>
            <ul class="flex flex-col gap-2 text-sm">
                @forelse($listing->priceChanges as $change)
                    <li>{{ $change->recorded_at->timezone('Europe/Vilnius')->format('Y-m-d H:i') }} — €{{ number_format($change->price_cents / 100, 2, '.', ' ') }}</li>
                @empty<li>No recorded price changes.</li>@endforelse
            </ul>
        </section>
        <section class="rounded-lg bg-white p-6 shadow-sm">
            <h2 class="mb-2 text-lg font-semibold">Delete advert</h2>
            <p class="mb-4 text-sm text-gray-600">This permanently removes the advert, its photos, favourites and price history.</p>
            <form method="POST" action="{{ route('listings.destroy', $listing->slug) }}" x-data @submit="if (!confirm('Permanently delete this advert and its photos?')) $event.preventDefault()">
                @csrf @method('DELETE')<x-danger-button>Delete advert</x-danger-button>
            </form>
        </section>
    </div>
</x-app-layout>
