<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-gray-800">{{ $carModel ? 'Edit' : 'Add model to' }} {{ $make->name }} {{ $carModel?->name }}</h1></x-slot>
    <div class="mx-auto flex max-w-4xl flex-col gap-6 px-4 py-8 sm:px-6">
        <a href="{{ route('admin.makes.edit', $make) }}" class="text-indigo-600 underline">Back to {{ $make->name }}</a>
        <p class="text-sm text-gray-600">The make cannot be changed. Renaming updates existing adverts; deactivation retains them and prevents new selections. The make must also be active for this model to be available.</p>
        <form method="POST" action="{{ $carModel ? route('admin.models.update', [$make, $carModel]) : route('admin.models.store', $make) }}" class="flex flex-col gap-4 rounded-lg bg-white p-5 shadow-sm">
            @csrf
            @if($carModel) @method('PUT') @endif
            <x-admin-reference-fields :entry="$carModel" />
            <x-primary-button class="self-start">{{ $carModel ? 'Save model' : 'Add model' }}</x-primary-button>
        </form>
    </div>
</x-app-layout>
