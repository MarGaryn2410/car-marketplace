<form method="POST" action="{{ route('search-histories.clear') }}">
    @csrf
    @method('DELETE')
    <input type="hidden" name="confirmation" value="1" />
    <x-danger-button type="submit">Clear all searches</x-danger-button>
</form>
