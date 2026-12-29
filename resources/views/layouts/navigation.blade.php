<nav x-data="{ open: false }" @keydown.escape.window="open = false" class="border-b border-line bg-paper" aria-label="Main navigation">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="flex min-h-20 items-center justify-between gap-3">
            <x-wordmark />
            <div class="flex items-center gap-2 sm:gap-3">
                @if (auth()->guest() || auth()->user()->can('sell', \App\Models\Listing::class))
                    <x-secondary-button :href="route('listings.create')" class="hidden sm:inline-flex"><span aria-hidden="true">+</span> Sell your car</x-secondary-button>
                @endif
                <a href="{{ auth()->check() ? route('favorites.index') : route('login') }}" class="relative flex h-11 min-w-11 items-center justify-center rounded-full border border-line px-2 hover:border-ink" aria-label="My favourites, {{ $navigationFavoriteCount }} saved adverts">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" class="h-5 w-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8Z"/></svg>
                    <span data-favourite-count="{{ $navigationFavoriteCount }}" class="absolute -right-1 -top-1 min-w-5 rounded-full bg-ink px-1 text-center text-[10px] font-bold leading-5 text-paper">{{ $navigationFavoriteCount }}</span>
                </a>
                @auth
                    <div class="hidden lg:block">
                        <x-dropdown align="right" width="48">
                            <x-slot name="trigger">
                                <button type="button" class="flex min-h-11 max-w-48 items-center gap-2 rounded-full border border-line px-4 text-sm font-semibold hover:border-ink" aria-label="Account menu" :aria-expanded="open.toString()">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" class="h-5 w-5 shrink-0" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path stroke-linecap="round" d="M5 21v-2a7 7 0 0 1 14 0v2"/></svg>
                                    <span class="truncate">{{ auth()->user()->name }}</span>
                                </button>
                            </x-slot>
                            <x-slot name="content">
                                @can('sell', \App\Models\Listing::class)
                                    <x-dropdown-link :href="route('listings.mine')">My listings</x-dropdown-link>
                                @endcan
                                <x-dropdown-link :href="route('favorites.index')">My favourites</x-dropdown-link>
                                <x-dropdown-link :href="route('search-histories.index')">My searches</x-dropdown-link>
                                <x-dropdown-link :href="route('profile.edit')">Profile</x-dropdown-link>
                                @can('access-admin')<x-dropdown-link :href="route('admin.listings.index')">Administration</x-dropdown-link>@endcan
                                <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="w-full px-4 py-3 text-left text-sm hover:bg-canvas">Log out</button></form>
                            </x-slot>
                        </x-dropdown>
                    </div>
                @else
                    <a href="{{ route('login') }}" class="market-link hidden lg:block">Sign in</a>
                    <a href="{{ route('register') }}" class="market-link hidden lg:block">Register</a>
                @endauth
                <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-controls="mobile-navigation" class="flex h-11 w-11 items-center justify-center rounded-full border border-line lg:hidden" aria-label="Toggle navigation">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" class="h-5 w-5" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
            </div>
        </div>
        <div id="mobile-navigation" x-cloak x-show="open" class="border-t border-line py-4 lg:hidden">
            <div class="flex flex-col gap-2">
                @if (auth()->guest() || auth()->user()->can('sell', \App\Models\Listing::class))
                    <x-secondary-button :href="route('listings.create')" class="self-start"><span aria-hidden="true">+</span> Sell your car</x-secondary-button>
                @endif
                <x-responsive-nav-link :href="auth()->check() ? route('favorites.index') : route('login')">My favourites</x-responsive-nav-link>
                @auth
                    <p class="break-words px-4 pt-3 text-sm font-semibold">{{ auth()->user()->name }}</p>
                    <x-responsive-nav-link :href="route('search-histories.index')">My searches</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('profile.edit')">Profile</x-responsive-nav-link>
                    @can('access-admin')<x-responsive-nav-link :href="route('admin.listings.index')">Administration</x-responsive-nav-link>@endcan
                    <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="w-full rounded-xl px-4 py-3 text-left text-sm font-semibold hover:bg-canvas">Log out</button></form>
                @else
                    <x-responsive-nav-link :href="route('login')">Sign in</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('register')">Register</x-responsive-nav-link>
                @endauth
            </div>
        </div>
    </div>
</nav>
