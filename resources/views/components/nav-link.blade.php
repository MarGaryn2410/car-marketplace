@props(['active'])

@php
$classes = ($active ?? false)
            ? 'inline-flex min-h-11 items-center rounded-full bg-ink px-4 text-sm font-semibold text-paper'
            : 'inline-flex min-h-11 items-center rounded-full px-4 text-sm font-medium text-muted hover:bg-canvas hover:text-ink';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
