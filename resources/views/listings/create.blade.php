<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-gray-800">Create a vehicle advert</h1></x-slot>
    <div class="mx-auto max-w-4xl px-4 py-8 sm:px-6">
        <div class="rounded-lg bg-white p-6 shadow-sm">
            <p class="mb-6 text-sm text-gray-600">Save your vehicle details as a draft, then add photos.</p>
            @include('listings.form')
        </div>
    </div>
</x-app-layout>
