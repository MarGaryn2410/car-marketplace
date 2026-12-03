<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-gray-800">Review matching photos</h1></x-slot>
    <div class="mx-auto flex max-w-6xl flex-col gap-6 px-4 py-8 sm:px-6">
        <a href="{{ route('admin.duplicates.index') }}" class="text-indigo-600 underline">Back to exact matches</a>
        <p class="text-gray-600">Identical original files do not establish fraud or vehicle ownership. Review the adverts and seller context before taking action.</p>
        <p class="break-all font-mono text-xs">{{ $sha256 }}</p>
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($photos as $photo)
                <article class="flex flex-col gap-3 rounded-lg bg-white p-5 shadow-sm">
                    <img src="{{ $photo->hasGeneratedConversion('preview') ? $photo->getUrl('preview') : $photo->getUrl() }}" alt="Matching photo for {{ $photo->model->make->name }} {{ $photo->model->carModel->name }}" loading="lazy" class="h-48 w-full rounded object-cover" />
                    <h2 class="font-semibold">{{ $photo->model->make->name }} {{ $photo->model->carModel->name }}</h2>
                    <p>Seller: {{ $photo->model->seller->name }}</p>
                    <p>Status: {{ \Illuminate\Support\Str::headline($photo->model->status->value) }}</p>
                    <a href="{{ route('listings.show', $photo->model->slug) }}" class="text-indigo-600 underline">Review advert</a>
                </article>
            @endforeach
        </div>
        {{ $photos->links() }}
    </div>
</x-app-layout>
