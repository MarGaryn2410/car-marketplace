@props(['status'])

@if ($status)
    <div role="status" {{ $attributes->merge(['class' => 'rounded-xl border border-ink bg-paper p-3 text-sm font-semibold text-ink']) }}>
        {{ $status }}
    </div>
@endif
