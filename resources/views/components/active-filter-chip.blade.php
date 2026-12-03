@props(['href', 'label', 'value'])
<a href="{{ $href }}" aria-label="Remove {{ $label }}: {{ $value }}" {{ $attributes->merge(['class' => 'flex max-w-full items-center gap-2 rounded-full border border-ink bg-ink px-3 py-2 text-xs font-semibold text-paper']) }}><span class="break-words">{{ $label }}: {{ $value }}</span><span aria-hidden="true">×</span></a>
