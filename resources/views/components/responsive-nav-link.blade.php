@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block w-full rounded-xl bg-ink px-4 py-3 text-start text-sm font-semibold text-paper'
            : 'block w-full rounded-xl px-4 py-3 text-start text-sm font-medium text-muted hover:bg-canvas hover:text-ink';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
