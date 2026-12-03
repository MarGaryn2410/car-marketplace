@props(['name'])
<svg {{ $attributes->merge(['class' => 'h-4 w-4 shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('mileage')
            <path d="M4 17a9 9 0 1 1 16 0M12 12l4-4M6 13h1m10 0h1M12 4v2" /><circle cx="12" cy="13" r="1" />
            @break
        @case('transmission')
            <path d="M6 4v16M18 4v8H6m6-8v16" /><circle cx="6" cy="4" r="1" /><circle cx="12" cy="4" r="1" /><circle cx="18" cy="4" r="1" />
            @break
        @case('fuel')
            <path d="M4 20V4h10v16M3 20h12M6 7h6v4H6m8 2h2a2 2 0 0 1 2 2v2a2 2 0 0 0 4 0V9l-4-4" />
            @break
        @default
            <path d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1 1 14 0Z" /><circle cx="12" cy="10" r="2" />
    @endswitch
</svg>
