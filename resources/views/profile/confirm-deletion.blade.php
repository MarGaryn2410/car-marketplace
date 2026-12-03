<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-gray-800">Confirm account deletion</h1></x-slot>
    <div class="mx-auto max-w-xl px-4 py-8">
        <form method="POST" action="{{ $confirmationUrl }}" class="flex flex-col gap-4 rounded-lg bg-white p-6 shadow-sm">
            @csrf
            @method('DELETE')
            <p>This permanently deletes your account, vehicle adverts, photos, favourites, price history and avatar. This action cannot be undone. If cleanup fails, some content may already be removed; your account remains available so you can retry.</p>
            <x-input-label for="deletion_password" value="Confirm your password" />
            <x-text-input id="deletion_password" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->userDeletion->get('password')" />
            <x-danger-button>Confirm permanent deletion</x-danger-button>
            <a href="{{ route('profile.edit') }}" class="text-indigo-600 underline">Keep my account</a>
        </form>
    </div>
</x-app-layout>
