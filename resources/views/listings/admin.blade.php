<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-gray-800">Advert administration</h1></x-slot>
    <div class="mx-auto max-w-6xl space-y-6 px-4 py-8 sm:px-6">
        <div class="flex flex-col gap-4">
            <a href="{{ route('admin.makes.index') }}" class="inline-block text-indigo-600 underline">Manage makes and models</a>
            <a href="{{ route('admin.duplicates.index') }}" class="inline-block text-indigo-600 underline">Review duplicate photos</a>
        </div>
        <p class="text-sm text-gray-600">Hide published adverts that need review. Releasing a hidden advert lets its owner publish it again after the usual checks.</p>
        @forelse($listings as $listing)
            <article class="space-y-3 rounded-lg bg-white p-5 shadow-sm">
                <h2 class="text-lg font-semibold">{{ $listing->make->name }} {{ $listing->carModel->name }} · {{ $listing->production_year }}</h2>
                <p class="text-sm text-gray-600">Seller: {{ $listing->seller->name }} · Status: {{ \Illuminate\Support\Str::headline($listing->status->value) }}</p>
                <a href="{{ route('listings.show', $listing->slug) }}" class="text-indigo-600 underline">Review advert</a>
                <x-admin-listing-actions :listing="$listing" />
            </article>
        @empty
            <p class="text-gray-600">No adverts to review.</p>
        @endforelse
        {{ $listings->links() }}
    </div>
</x-app-layout>
