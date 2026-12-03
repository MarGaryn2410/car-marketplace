@props(['listing', 'context' => 'admin-listings'])

@can('hide', $listing)
    <form method="POST" action="{{ route('admin.listings.hide', $listing->slug) }}">
        @csrf
        <input type="hidden" name="return_to" value="{{ $context }}" />
        @if($context === 'photo-review')
            <input type="hidden" name="similar_page" value="{{ \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage('similar_page') }}" />
            <input type="hidden" name="page" value="{{ \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage() }}" />
        @endif
        <x-danger-button :aria-label="'Hide advert #'.$listing->id">Hide advert</x-danger-button>
    </form>
@endcan
@can('unhide', $listing)
    <form method="POST" action="{{ route('admin.listings.unhide', $listing->slug) }}">
        @csrf
        @method('DELETE')
        <input type="hidden" name="return_to" value="{{ $context }}" />
        @if($context === 'photo-review')
            <input type="hidden" name="similar_page" value="{{ \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage('similar_page') }}" />
            <input type="hidden" name="page" value="{{ \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage() }}" />
        @endif
        <x-secondary-button type="submit" :aria-label="'Release advert #'.$listing->id.' to owner'">Release to owner</x-secondary-button>
    </form>
@endcan
