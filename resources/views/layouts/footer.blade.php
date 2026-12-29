<footer class="border-t border-line bg-paper">
    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-10 sm:grid-cols-3 sm:px-6 lg:px-8">
        <div class="flex flex-col items-start gap-3">
            <x-wordmark />
            <p class="max-w-xs text-sm leading-6 text-muted">Passenger cars in Lithuania. Clear asking prices and advert details in one place.</p>
        </div>
        <nav aria-label="Marketplace links" class="flex flex-col items-start gap-3">
            <h2 class="text-xs font-bold uppercase tracking-wider">Marketplace</h2>
            <a href="{{ route('listings.index') }}" class="market-link">Browse cars</a>
            @if (auth()->guest() || auth()->user()->can('sell', \App\Models\Listing::class))
                <a href="{{ route('listings.create') }}" class="market-link">Sell your car</a>
            @endif
            <a href="{{ auth()->check() ? route('favorites.index') : route('login') }}" class="market-link">My favourites</a>
        </nav>
        <nav aria-label="Account links" class="flex flex-col items-start gap-3">
            <h2 class="text-xs font-bold uppercase tracking-wider">Your account</h2>
            @auth
                @can('sell', \App\Models\Listing::class)
                    <a href="{{ route('listings.mine') }}" class="market-link">My listings</a>
                @endcan
                <a href="{{ route('profile.edit') }}" class="market-link">Profile</a>
            @else
                <a href="{{ route('login') }}" class="market-link">Sign in</a>
                <a href="{{ route('register') }}" class="market-link">Create an account</a>
            @endauth
        </nav>
    </div>
    <div class="border-t border-line px-4 py-5 text-center text-xs leading-5 text-muted">
        Estimates are based on adverts on this site. Asking-price comparisons are not valuations.
    </div>
</footer>
