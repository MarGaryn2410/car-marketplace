@props(['href' => null])
@if($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => 'market-button-secondary']) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'button', 'class' => 'market-button-secondary']) }}>{{ $slot }}</button>
@endif
