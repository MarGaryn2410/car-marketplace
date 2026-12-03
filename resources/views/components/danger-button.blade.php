<button {{ $attributes->merge(['type' => 'submit', 'class' => 'market-button-primary']) }}>
    {{ $slot }}
</button>
