<?php

namespace App\Services;

use App\Models\SearchHistory;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class RecordSearchHistory
{
    /**
     * @param  array<string, mixed>  $filters  Canonical validated catalogue filters.
     */
    public function record(?User $user, array $filters): void
    {
        if ($user === null || (int) ($filters['page'] ?? 1) !== 1) {
            return;
        }

        unset($filters['page']);

        if (Arr::except($filters, ['sort']) === []) {
            return;
        }

        ksort($filters);
        $encodedFilters = json_encode($filters, JSON_THROW_ON_ERROR);
        $hash = hash('sha256', $encodedFilters);
        $limit = max(1, (int) config('marketplace.search_history.limit', 15));

        DB::transaction(function () use ($user, $encodedFilters, $hash, $limit): void {
            $owner = User::query()->select('id')->whereKey($user->id)->lockForUpdate()->first();

            if ($owner === null) {
                return;
            }

            $now = now();
            SearchHistory::query()->upsert([
                'user_id' => $owner->id,
                'filters' => $encodedFilters,
                'filters_hash' => $hash,
                'last_searched_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ], ['user_id', 'filters_hash'], ['last_searched_at', 'updated_at']);

            $retainedIds = $owner->searchHistories()
                ->orderByDesc('last_searched_at')->orderByDesc('id')->limit($limit)->pluck('id');

            $owner->searchHistories()->whereNotIn('id', $retainedIds)->delete();
        });
    }
}
