<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-gray-800">Makes and models</h1></x-slot>
    <div class="mx-auto flex max-w-4xl flex-col gap-6 px-4 py-8 sm:px-6">
        <a href="{{ route('admin.listings.index') }}" class="text-indigo-600 underline">Back to advert administration</a>
        <form method="POST" action="{{ route('admin.makes.store') }}" class="flex flex-col gap-4 rounded-lg bg-white p-5 shadow-sm">
            @csrf
            <h2 class="text-lg font-semibold">Add make</h2>
            <x-admin-reference-fields />
            <x-primary-button class="self-start">Add make</x-primary-button>
        </form>
        <div class="flex flex-col gap-3">
            @forelse($makes as $make)
                <a href="{{ route('admin.makes.edit', $make) }}" class="rounded-lg bg-white p-4 text-indigo-700 shadow-sm underline">{{ $make->name }} — {{ $make->is_active ? 'Active' : 'Inactive' }} · {{ $make->car_models_count }} models</a>
            @empty
                <p>No makes yet.</p>
            @endforelse
        </div>
        {{ $makes->links() }}
    </div>
</x-app-layout>
