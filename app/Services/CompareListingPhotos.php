<?php

namespace App\Services;

use App\Models\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class CompareListingPhotos
{
    private const BIT_COUNTS = [0, 1, 1, 2, 1, 2, 2, 3, 1, 2, 2, 3, 2, 3, 3, 4];

    public function hammingDistance(string $first, string $second): ?int
    {
        if (preg_match('/\A[0-9a-f]{16}\z/i', $first) !== 1 || preg_match('/\A[0-9a-f]{16}\z/i', $second) !== 1) {
            return null;
        }

        $distance = 0;
        for ($index = 0; $index < 16; $index++) {
            $distance += self::BIT_COUNTS[hexdec($first[$index]) ^ hexdec($second[$index])];
        }

        return $distance;
    }

    /**
     * @return array{
     *     pairs: list<array{first: Media, second: Media, distance: int}>,
     *     total: int, threshold: int|null, missing_hash_count: int, comparison_count: int
     * }
     */
    public function review(int $page = 1, int $perPage = 20): array
    {
        $morphClass = (new Listing)->getMorphClass();
        $missing = Media::where('model_type', $morphClass)->where('collection_name', Listing::PHOTO_COLLECTION)
            ->whereIn('model_id', Listing::select('id'))
            ->where(fn (Builder $query): Builder => $query->whereNull('phash')->orWhere('phash', ''))->count();
        $configured = config('marketplace.image_analysis.phash_threshold');
        $threshold = is_int($configured) || is_string($configured)
            ? filter_var($configured, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 64]])
            : false;
        $result = ['pairs' => [], 'total' => 0, 'threshold' => $threshold === false ? null : $threshold, 'missing_hash_count' => $missing, 'comparison_count' => 0];

        if ($threshold === false) {
            return $result;
        }

        $candidates = DB::table('media as a')
            ->join('listings as advert_a', 'advert_a.id', '=', 'a.model_id')
            ->join('media as b', fn (JoinClause $join) => $join->on('a.id', '<', 'b.id')->on('a.model_id', '!=', 'b.model_id'))
            ->join('listings as advert_b', fn (JoinClause $join) => $join->on('advert_b.id', '=', 'b.model_id')
                ->on('advert_a.make_id', '=', 'advert_b.make_id')->on('advert_a.car_model_id', '=', 'advert_b.car_model_id'))
            ->where('a.model_type', $morphClass)->where('b.model_type', $morphClass)
            ->where('a.collection_name', Listing::PHOTO_COLLECTION)->where('b.collection_name', Listing::PHOTO_COLLECTION)
            ->whereNotNull('a.phash')->whereNotNull('b.phash')
            ->where('a.phash', '!=', '')->where('b.phash', '!=', '')
            ->select(['a.id as first_id', 'b.id as second_id', 'a.phash as first_hash', 'b.phash as second_hash'])
            ->orderBy('a.id')->orderBy('b.id')->cursor();
        $page = max(1, $page);
        $perPage = max(1, $perPage);
        $offset = ($page - 1) * $perPage;
        $window = [];

        foreach ($candidates as $candidate) {
            $distance = $this->hammingDistance($candidate->first_hash, $candidate->second_hash);
            if ($distance === null) {
                continue;
            }
            $result['comparison_count']++;
            if ($distance > $threshold) {
                continue;
            }
            if ($result['total'] >= $offset && count($window) < $perPage) {
                $window[] = ['first_id' => $candidate->first_id, 'second_id' => $candidate->second_id, 'distance' => $distance];
            }
            $result['total']++;
        }

        $ids = array_unique(array_merge(array_column($window, 'first_id'), array_column($window, 'second_id')));
        $photos = Media::with(['model.make', 'model.carModel'])->whereIn('id', $ids)->get()->keyBy('id');
        foreach ($window as $pair) {
            $first = $photos->get($pair['first_id']);
            $second = $photos->get($pair['second_id']);
            if ($first?->model === null || $second?->model === null) {
                continue;
            }
            $result['pairs'][] = ['first' => $first, 'second' => $second, 'distance' => $pair['distance']];
        }

        return $result;
    }
}
