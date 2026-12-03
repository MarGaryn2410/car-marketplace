@props(['message'])

<div x-data="{ visible: true }" x-show="visible" role="status" aria-live="polite" aria-atomic="true"
    {{ $attributes->merge(['class' => 'fixed inset-x-4 bottom-4 z-[90] flex items-start gap-3 rounded-2xl border border-ink bg-paper p-4 text-sm text-ink shadow-lg sm:left-auto sm:right-6 sm:bottom-6 sm:max-w-md']) }}>
    <p class="min-w-0 flex-1 break-words">{{ $message }}</p>
    <button x-cloak type="button" @click="visible = false" class="shrink-0 rounded-full border border-line px-3 py-2 text-xs font-semibold hover:border-ink" aria-label="Dismiss success notification">Dismiss</button>
</div>
