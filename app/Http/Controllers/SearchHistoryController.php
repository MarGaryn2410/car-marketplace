<?php

namespace App\Http\Controllers;

use App\Models\SearchHistory;
use App\Services\SearchHistoryPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SearchHistoryController extends Controller
{
    public function index(Request $request, SearchHistoryPresenter $presenter): View
    {
        Gate::authorize('viewAny', SearchHistory::class);
        $histories = $request->user()->searchHistories()->orderByDesc('last_searched_at')->orderByDesc('id')->get();

        return view('search-histories.index', ['entries' => $presenter->present($histories)]);
    }

    public function rerun(SearchHistory $searchHistory, SearchHistoryPresenter $presenter): RedirectResponse
    {
        abort_unless(Gate::allows('view', $searchHistory), 404);
        $entry = $presenter->present(collect([$searchHistory]))->first();

        return redirect()->route('listings.index', $entry['filters']);
    }

    public function destroy(SearchHistory $searchHistory): RedirectResponse
    {
        abort_unless(Gate::allows('delete', $searchHistory), 404);
        $searchHistory->delete();

        return redirect()->route('search-histories.index')->with('status', 'Search removed from your history.');
    }

    public function confirmClear(): View
    {
        Gate::authorize('deleteAny', SearchHistory::class);

        return view('search-histories.confirm-clear');
    }

    public function clear(Request $request): RedirectResponse
    {
        Gate::authorize('deleteAny', SearchHistory::class);
        $request->validate(['confirmation' => ['required', 'accepted']]);
        $request->user()->searchHistories()->delete();

        return redirect()->route('search-histories.index')->with('status', 'Your search history has been cleared.');
    }
}
