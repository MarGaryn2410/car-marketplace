<?php

use App\Models\CarModel;
use App\Models\Make;
use App\Models\SearchHistory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;

test('search history preserves filter arrays and timestamps and belongs to its user', function () {
    $user = User::factory()->create();
    $models = CarModel::factory()->for(Make::factory()->create())->count(2)->create();
    $filters = ['make_id' => $models[0]->make_id, 'min_year' => 2015, 'car_model_ids' => $models->modelKeys()];

    $history = $user->searchHistories()->create([
        'filters' => $filters,
        'filters_hash' => hash('sha256', json_encode($filters, JSON_THROW_ON_ERROR)),
        'last_searched_at' => '2026-11-24 12:00:00',
    ])->fresh();

    $this->assertModelExists($history);
    expect($history->filters)->toBe($filters);
    expect($history->last_searched_at->format('Y-m-d H:i:s'))->toBe('2026-11-24 12:00:00');
    expect($history->created_at)->not->toBeNull();
    expect($history->updated_at)->not->toBeNull();
    expect($history->user->is($user))->toBeTrue();
    expect($user->searchHistories->modelKeys())->toBe([$history->id]);
});

test('the factory fingerprints the supplied filters instead of its default query', function () {
    $history = SearchHistory::factory()->create(['filters' => ['q' => 'Audi A4']])->fresh();

    expect($history->filters)->toBe(['q' => 'Audi A4']);
    expect($history->filters_hash)->toBe(hash('sha256', '{"q":"Audi A4"}'));
});

test('the same filter hash cannot appear twice for one user', function () {
    $history = SearchHistory::factory()->create(['filters' => ['q' => 'Audi A4']]);

    expect(fn () => SearchHistory::factory()->for($history->user)->create(['filters' => ['q' => 'Audi A4']]))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('different users can have the same filter hash and each relationship retrieves only its own history', function () {
    $first = SearchHistory::factory()->create(['filters' => ['q' => 'Audi A4']]);
    $second = SearchHistory::factory()->create(['filters' => ['q' => 'Audi A4']]);

    $this->assertDatabaseCount('search_histories', 2);
    expect($first->filters_hash)->toBe($second->filters_hash);
    expect($first->user->searchHistories->modelKeys())->toBe([$first->id]);
    expect($second->user->searchHistories->modelKeys())->toBe([$second->id]);
});

test('deleting a user cascades their search history and preserves another users history', function () {
    $owned = SearchHistory::factory()->create();
    $other = SearchHistory::factory()->create();

    $owned->user->delete();

    $this->assertModelMissing($owned);
    $this->assertModelExists($other);
    $this->assertModelExists($other->user);
});

test('search history cannot reference a missing user', function () {
    $user = User::factory()->create();
    $user->delete();

    expect(fn () => SearchHistory::factory()->for($user)->create())
        ->toThrow(QueryException::class);
});
