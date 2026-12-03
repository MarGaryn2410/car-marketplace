@props(['disabled' => false])

<textarea @disabled($disabled) {{ $attributes->merge([
'class' => 'market-input'
]) }}>
{{ $slot }}
</textarea>
