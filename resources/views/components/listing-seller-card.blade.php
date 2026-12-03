@props(['listing', 'headingId' => 'seller-heading', 'inverse' => false])

<section aria-labelledby="{{ $headingId }}" {{ $attributes->class(['flex flex-col gap-4', 'market-card p-5 sm:p-6' => !$inverse, 'rounded-2xl border border-paper/30 bg-ink p-4 text-paper' => $inverse]) }}>
    <h2 id="{{ $headingId }}" class="text-lg font-bold">Contact seller</h2>
    <div class="flex items-center gap-3">
        <span aria-hidden="true" @class(['flex h-11 w-11 shrink-0 items-center justify-center rounded-full border text-lg font-bold', 'border-line bg-canvas' => !$inverse, 'border-paper/30 bg-paper text-ink' => $inverse])>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($listing->seller->name, 0, 1)) }}</span>
        <a href="{{ route('profile.show', $listing->seller->username) }}" class="min-w-0 break-words text-lg font-semibold underline underline-offset-4">{{ $listing->seller->name }}</a>
    </div>
    <dl class="grid grid-cols-2 gap-4 text-sm">
        <div><dt @class(['text-xs', 'text-muted' => !$inverse, 'text-line' => $inverse])>Member since</dt><dd class="mt-1 font-semibold">{{ $listing->seller->created_at->format('Y-m') }}</dd></div>
        <div><dt @class(['text-xs', 'text-muted' => !$inverse, 'text-line' => $inverse])>Published adverts</dt><dd class="mt-1 font-semibold">{{ $listing->seller->published_listings_count }}</dd></div>
    </dl>
    @if($listing->seller->hasVerifiedEmail())
        <p @class(['text-xs', 'text-muted' => !$inverse, 'text-line' => $inverse])>Email address confirmed</p>
    @endif
    @auth
        @if($inverse)
            <x-secondary-button href="tel:{{ $listing->contact_phone }}" class="break-all text-center">{{ $listing->contact_phone }}</x-secondary-button>
        @else
            <x-primary-button href="tel:{{ $listing->contact_phone }}" class="break-all text-center">{{ $listing->contact_phone }}</x-primary-button>
        @endif
    @else
        @if($inverse)
            <x-secondary-button :href="route('login')" class="text-center">Sign in to see contact details</x-secondary-button>
        @else
            <x-primary-button :href="route('login')" class="text-center">Sign in to see contact details</x-primary-button>
        @endif
    @endauth
</section>
