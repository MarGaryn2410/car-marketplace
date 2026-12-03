<?php

namespace App\Services;

use App\Models\CarModel;
use App\Models\Make;
use App\Models\SearchHistory;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SearchHistoryPresenter
{
    /**
     * @param  Collection<int, SearchHistory>  $histories
     * @return Collection<int, array{history: SearchHistory, summary: string, filters: array<string, mixed>, has_unavailable_references: bool}>
     */
    public function present(Collection $histories): Collection
    {
        $makeIds = $histories->pluck('filters.make_id')->filter(fn (mixed $id): bool => $id !== null && $id !== '')->unique()->values()->all();
        $modelIds = $histories->flatMap(fn (SearchHistory $history): array => $history->filters['car_model_ids'] ?? [])->unique()->values()->all();
        $makes = $makeIds === [] ? collect() : Make::whereKey($makeIds)->get()->keyBy('id');
        $models = $modelIds === [] ? collect() : CarModel::whereKey($modelIds)->get()->keyBy('id');

        return $histories->map(function (SearchHistory $history) use ($makes, $models): array {
            $filters = Arr::except($history->filters ?? [], ['page']);
            $parts = [];
            $unavailable = false;
            $makeId = $filters['make_id'] ?? null;
            $make = $makeId === null ? null : $makes->get($makeId);

            if ($makeId !== null) {
                $parts[] = $make?->name ?? 'Unavailable make';
                if ($make === null) {
                    unset($filters['make_id']);
                    $unavailable = true;
                }
            }

            $modelNames = [];
            $validModelIds = [];
            foreach ($filters['car_model_ids'] ?? [] as $modelId) {
                $model = $models->get($modelId);
                if ($make !== null && $model !== null && (int) $model->make_id === (int) $makeId) {
                    $modelNames[] = $model->name;
                    $validModelIds[] = (int) $modelId;
                } else {
                    $unavailable = true;
                }
            }
            if (count($validModelIds) < count($filters['car_model_ids'] ?? [])) {
                $modelNames[] = 'Unavailable model';
            }
            if ($modelNames !== []) {
                $vehicle = implode(', ', $modelNames);
                if ($make !== null) {
                    $parts[0] .= ' '.$vehicle;
                } else {
                    $parts[] = $vehicle;
                }
            }
            if ($validModelIds === []) {
                unset($filters['car_model_ids']);
            } else {
                sort($validModelIds, SORT_NUMERIC);
                $filters['car_model_ids'] = $validModelIds;
            }

            if (isset($filters['q'])) {
                $parts[] = 'Search: “'.$filters['q'].'”';
            }
            foreach ([
                ['min_year', 'max_year', fn (int $value): string => (string) $value],
                ['min_price', 'max_price', fn (int $value): string => '€'.number_format($value, 0, '.', ' ')],
                ['min_mileage', 'max_mileage', fn (int $value): string => number_format($value, 0, '.', ' ').' km'],
            ] as [$from, $to, $format]) {
                $range = $this->range($filters, $from, $to, $format);
                if ($range !== null) {
                    $parts[] = $range;
                }
            }
            foreach (['fuel_type', 'transmission', 'region'] as $field) {
                if (isset($filters[$field])) {
                    $parts[] = Str::headline($filters[$field]).($field === 'region' ? ' county' : '');
                }
            }
            if (isset($filters['sort'])) {
                $parts[] = 'Sort: '.match ($filters['sort']) {
                    'price_asc' => 'lowest price',
                    'price_desc' => 'highest price',
                    'mileage_asc' => 'lowest mileage',
                    default => 'newest first',
                };
            }

            return [
                'history' => $history,
                'summary' => $parts === [] ? 'All cars' : implode(' · ', $parts),
                'filters' => $filters,
                'has_unavailable_references' => $unavailable,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function range(array $filters, string $from, string $to, Closure $format): ?string
    {
        if (isset($filters[$from], $filters[$to])) {
            return $format((int) $filters[$from]).'–'.$format((int) $filters[$to]);
        }

        if (isset($filters[$from])) {
            return 'from '.$format((int) $filters[$from]);
        }

        return isset($filters[$to]) ? 'up to '.$format((int) $filters[$to]) : null;
    }
}
