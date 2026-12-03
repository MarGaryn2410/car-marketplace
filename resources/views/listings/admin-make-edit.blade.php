<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-gray-800">Manage {{ $make->name }}</h1></x-slot>
    <div class="mx-auto flex max-w-4xl flex-col gap-6 px-4 py-8 sm:px-6">
        <a href="{{ route('admin.makes.index') }}" class="text-indigo-600 underline">Back to makes</a>
        <p class="text-sm text-gray-600">Renaming updates the name displayed on existing adverts. Deactivation retains adverts and models, but prevents new adverts from choosing this make. Reactivating the make preserves each model's own active setting.</p>
        <form method="POST" action="{{ route('admin.makes.update', $make) }}" class="flex flex-col gap-4 rounded-lg bg-white p-5 shadow-sm">
            @csrf
            @method('PUT')
            <h2 class="text-lg font-semibold">Edit make</h2>
            <x-admin-reference-fields :entry="$make" />
            <x-primary-button class="self-start">Save make</x-primary-button>
        </form>
        <a href="{{ route('admin.models.create', $make) }}" class="text-indigo-600 underline">Add model to {{ $make->name }}</a>
        <div class="flex flex-col gap-3">
            @forelse($carModels as $carModel)
                <a href="{{ route('admin.models.edit', [$make, $carModel]) }}" class="rounded-lg bg-white p-4 text-indigo-700 shadow-sm underline">{{ $carModel->name }} — {{ $carModel->is_active ? 'Active' : 'Inactive' }}</a>
            @empty
                <p>No models yet.</p>
            @endforelse
        </div>
        {{ $carModels->links() }}
    </div>
</x-app-layout>
