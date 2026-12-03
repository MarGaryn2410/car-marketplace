@props(['href' => null])
@if($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => 'market-button-primary']) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'submit', 'class' => 'market-button-primary']) }}>{{ $slot }}</button>
@endif
