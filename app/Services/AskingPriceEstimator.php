<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Enums\VehicleCondition;
use App\Models\Listing;

class AskingPriceEstimator
{
    /**
     * @return array{
     *     available: bool, reason: ?string, comparable_count: int,
     *     median_cents: ?int, lower_quartile_cents: ?int, upper_quartile_cents: ?int,
     *     year_from: int, year_to: int, mileage_from: int, mileage_to: int,
     *     widened: bool, narrow_variants: bool, sample_limited: bool,
     *     minimum_comparables: int, maximum_candidates: int, comparable_ids: list<int>,
     *     price_position: null|array{difference_cents: int, percentage_tenths: int, state: string,
     *         lower_percent: int, upper_percent: int, median_percent: int, asking_percent: int}
     * }
     */
    public function estimate(Listing $listing, bool $narrowVariants = false): array
    {
        $minimum = max(5, (int) config('marketplace.price_estimation.minimum_comparables', 5));
        $maximum = max($minimum, (int) config('marketplace.price_estimation.maximum_candidates', 500));
        $result = [
            'available' => false,
            'reason' => 'insufficient_data',
            'comparable_count' => 0,
            'median_cents' => null,
            'lower_quartile_cents' => null,
            'upper_quartile_cents' => null,
            'year_from' => $listing->production_year,
            'year_to' => $listing->production_year,
            'mileage_from' => $listing->mileage,
            'mileage_to' => $listing->mileage,
            'widened' => false,
            'narrow_variants' => $narrowVariants,
            'sample_limited' => false,
            'minimum_comparables' => $minimum,
            'maximum_candidates' => $maximum,
            'comparable_ids' => [],
            'price_position' => null,
        ];

        if ($listing->condition === VehicleCondition::Damaged) {
            $result['reason'] = 'damaged_vehicle';

            return $result;
        }

        foreach (config('marketplace.price_estimation.windows', []) as $index => $window) {
            $mileageTolerance = max($window['minimum_mileage_tolerance'], intdiv($listing->mileage * $window['mileage_percent'] + 99, 100));
            $result['year_from'] = max(1900, $listing->production_year - $window['year_tolerance']);
            $result['year_to'] = min((int) now()->year, $listing->production_year + $window['year_tolerance']);
            $result['mileage_from'] = max(0, $listing->mileage - $mileageTolerance);
            $result['mileage_to'] = min(4294967295, $listing->mileage + $mileageTolerance);
            $result['widened'] = $index > 0;

            $query = Listing::where('status', ListingStatus::Published)
                ->where('make_id', $listing->make_id)
                ->where('car_model_id', $listing->car_model_id)
                ->where('condition', VehicleCondition::Used)
                ->where('price_cents', '>', 0)
                ->where('id', '!=', $listing->id)
                ->whereBetween('production_year', [$result['year_from'], $result['year_to']])
                ->whereBetween('mileage', [$result['mileage_from'], $result['mileage_to']]);

            if ($narrowVariants) {
                $query->where('fuel_type', $listing->fuel_type)->where('transmission', $listing->transmission);
            }

            $candidates = $query->orderByRaw('COALESCE(price_changed_at, published_at, created_at) DESC')
                ->orderByDesc('id')->limit($maximum + 1)->get(['id', 'price_cents', 'vin']);
            $result['sample_limited'] = $candidates->count() > $maximum;
            $subjectVin = strtoupper(trim($listing->vin ?? ''));
            $seenVins = [];
            $prices = [];
            $ids = [];

            foreach ($candidates->take($maximum) as $candidate) {
                $vin = strtoupper(trim($candidate->vin ?? ''));

                if ($vin !== '' && ($vin === $subjectVin || isset($seenVins[$vin]))) {
                    continue;
                }

                if ($vin !== '') {
                    $seenVins[$vin] = true;
                }

                $prices[] = $candidate->price_cents;
                $ids[] = $candidate->id;
            }

            $result['comparable_count'] = count($prices);
            $result['comparable_ids'] = $ids;

            if (count($prices) < $minimum) {
                continue;
            }

            sort($prices, SORT_NUMERIC);
            $result['available'] = true;
            $result['reason'] = null;
            $result['median_cents'] = $this->quartile($prices, 2);
            $result['lower_quartile_cents'] = $this->quartile($prices, 1);
            $result['upper_quartile_cents'] = $this->quartile($prices, 3);
            $result['price_position'] = $this->pricePosition(
                $listing->price_cents,
                $result['median_cents'],
                $result['lower_quartile_cents'],
                $result['upper_quartile_cents'],
            );

            return $result;
        }

        return $result;
    }

    /**
     * @return array{difference_cents: int, percentage_tenths: int, state: string,
     *     lower_percent: int, upper_percent: int, median_percent: int, asking_percent: int}
     */
    private function pricePosition(int $asking, int $median, int $lower, int $upper): array
    {
        $difference = $asking - $median;
        $percentageTenths = intdiv(abs($difference) * 1000 + intdiv($median, 2), $median);
        $padding = max(1, intdiv(max($upper, $asking) - min($lower, $asking), 4));
        $start = max(0, min($lower, $asking) - $padding);
        $end = max($upper, $asking) + $padding;
        $span = $end - $start;

        return [
            'difference_cents' => $difference,
            'percentage_tenths' => $difference < 0 ? -$percentageTenths : $percentageTenths,
            'state' => $asking < $lower ? 'below' : ($asking > $upper ? 'above' : 'within'),
            'lower_percent' => intdiv(($lower - $start) * 100, $span),
            'upper_percent' => intdiv(($upper - $start) * 100, $span),
            'median_percent' => intdiv(($median - $start) * 100, $span),
            'asking_percent' => intdiv(($asking - $start) * 100, $span),
        ];
    }

    /**
     * Calculate a type-7 quartile on sorted cents, rounding half a cent upward.
     *
     * @param  non-empty-list<int>  $prices
     *
     * @see https://stat.ethz.ch/R-manual/R-devel/library/stats/html/quantile.html
     */
    private function quartile(array $prices, int $quarter): int
    {
        $position = (count($prices) - 1) * $quarter;
        $index = intdiv($position, 4);
        $remainder = $position % 4;
        $lower = $prices[$index];
        $upper = $prices[min($index + 1, count($prices) - 1)];

        return $lower + intdiv(($upper - $lower) * $remainder + 2, 4);
    }
}
