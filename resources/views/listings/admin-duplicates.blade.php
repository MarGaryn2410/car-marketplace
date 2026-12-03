<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-ink">Photo review suggestions</h1></x-slot>
    <div class="mx-auto flex max-w-6xl flex-col gap-6 px-4 py-8 sm:px-6">
        <a href="{{ route('admin.listings.index') }}" class="market-link underline">Back to advert administration</a>
        <section id="visually-similar-photos" class="flex scroll-mt-6 flex-col gap-5" aria-labelledby="similar-photos-heading">
            <h2 id="similar-photos-heading" class="text-xl font-bold">Visually similar photos</h2>
            <p class="text-sm text-muted">Possible duplicate, for review. Suggestions compare photos from different adverts with the same make and model, including private adverts. They are not proof of fraud or vehicle ownership. No automatic action is taken.</p>
            <p class="text-sm"><span class="font-semibold">{{ number_format($photosWithoutPhash) }}</span> listing photos have no pHash yet. They are excluded from this comparison; no existing photos are processed by opening this page.</p>
            @if($similarityThreshold === null)
                <div class="market-card p-5"><p class="font-semibold">A similarity threshold has not been configured.</p><p class="mt-2 text-sm text-muted">Configure PHASH_DISTANCE_THRESHOLD as an integer from 0 to 64. Choose the review threshold from the evaluation before using suggestions.</p></div>
            @else
                <p class="text-sm text-muted">Showing distance ≤ {{ $similarityThreshold }} out of 64 bits. Smaller distances mean closer image hashes, not confirmed duplicates. {{ number_format($photoComparisonCount) }} eligible photo pairs compared.</p>
                @forelse($similarPairs as $pair)
                    <article class="market-card flex flex-col gap-4 p-5" aria-label="Possible duplicate, for review">
                        <div class="flex flex-wrap items-center justify-between gap-3"><h3 class="font-bold">Possible duplicate, for review</h3><span class="rounded-full border border-ink px-3 py-1 text-sm font-semibold">Distance: {{ $pair['distance'] }} / 64</span></div>
                        <div class="grid gap-5 md:grid-cols-2">
                            @foreach(['first' => 'Advert A', 'second' => 'Advert B'] as $key => $label)
                                @php($photo = $pair[$key])
                                @php($advert = $photo->model)
                                <div class="flex min-w-0 flex-col gap-3">
                                    <p class="text-xs font-bold uppercase tracking-wide text-muted">{{ $label }} · Photo #{{ $photo->id }}</p>
                                    @if($photo->hasGeneratedConversion('preview'))
                                        <img src="{{ $photo->getUrl('preview') }}" alt="{{ $label }}: {{ $advert->make->name }} {{ $advert->carModel->name }} {{ $advert->production_year }}" loading="lazy" class="h-56 w-full rounded-xl bg-canvas object-contain" />
                                    @else
                                        <p class="flex h-56 items-center justify-center rounded-xl border border-line bg-canvas text-sm text-muted">Photo preview unavailable</p>
                                    @endif
                                    <a href="{{ route('listings.show', $advert->slug) }}" class="market-link break-words font-semibold underline">{{ $advert->make->name }} {{ $advert->carModel->name }} {{ $advert->production_year }} · Advert #{{ $advert->id }}</a>
                                    <p class="text-sm text-muted">Status: {{ \Illuminate\Support\Str::headline($advert->status->value) }}</p>
                                    <x-admin-listing-actions :listing="$advert" context="photo-review" />
                                </div>
                            @endforeach
                        </div>
                    </article>
                @empty
                    <p class="market-card p-5 text-sm">No visually similar photo pairs within the configured threshold.</p>
                @endforelse
                {{ $similarPairs->links() }}
            @endif
        </section>
        <section id="exact-photo-matches" class="flex scroll-mt-6 flex-col gap-5 border-t border-line pt-6" aria-labelledby="exact-photos-heading">
            <h2 id="exact-photos-heading" class="text-xl font-bold">Exact photo matches</h2>
            <p class="text-muted">These original files have identical SHA-256 hashes across different adverts. A match is a reason to review, not proof of fraud. Resized, cropped or re-encoded images may not match. Photos without a stored hash are excluded.</p>
            @forelse($groups as $group)
                <a href="{{ route('admin.duplicates.show', $group->sha256) }}" class="market-card flex flex-col gap-2 p-5 text-ink underline">
                    <span>{{ $group->listing_count }} adverts share this file</span>
                    <span class="break-all font-mono text-xs">{{ $group->sha256 }}</span>
                </a>
            @empty
                <p>No exact photo matches across different adverts.</p>
            @endforelse
            {{ $groups->links() }}
        </section>
    </div>
</x-app-layout>
