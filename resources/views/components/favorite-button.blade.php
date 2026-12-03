@props(['listing', 'saved' => false, 'iconOnly' => false])

@if($saved || $listing->status === \App\Enums\ListingStatus::Published)
    @auth
        <form method="POST" action="{{ route($saved ? 'favorites.destroy' : 'favorites.store', $listing->slug) }}">
            @csrf
            @if($saved) @method('DELETE') @endif
            <button type="submit" aria-pressed="{{ $saved ? 'true' : 'false' }}" aria-label="{{ $saved ? 'Remove favourite' : 'Save favourite' }}" @class(['market-button', 'border border-ink bg-ink text-paper' => $saved, 'border border-line bg-paper text-ink hover:border-ink' => !$saved, '!h-11 !w-11 !p-0' => $iconOnly])>
                <x-heart-icon :filled="$saved" />
                <span @class(['sr-only' => $iconOnly])>{{ $saved ? 'Remove favourite' : 'Save favourite' }}</span>
            </button>
        </form>
    @else
        <a href="{{ route('login') }}" @class(['market-link', 'inline-flex h-11 w-11 items-center justify-center rounded-full border border-line bg-paper' => $iconOnly, 'underline' => !$iconOnly])>@if($iconOnly)<x-heart-icon />@endif<span @class(['sr-only' => $iconOnly])>Sign in to save this advert</span></a>
    @endauth
@endif
