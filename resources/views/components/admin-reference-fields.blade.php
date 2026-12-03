@props(['entry' => null])
<div>
    <x-input-label for="name" value="Name" />
    <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name', $entry?->name)" required maxlength="255" />
    <x-input-error :messages="$errors->get('name')" class="mt-2" />
</div>
<div>
    <input type="hidden" name="is_active" value="0" />
    <label class="inline-flex items-center gap-2">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $entry?->is_active ?? true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" />
        <span class="text-sm text-gray-700">Active for new adverts</span>
    </label>
    <x-input-error :messages="$errors->get('is_active')" class="mt-2" />
</div>
