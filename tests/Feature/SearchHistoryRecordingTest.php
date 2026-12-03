<?php

use App\Enums\ListingStatus;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\Make;
use App\Models\SearchHistory;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;

test('signed in users record text only searches including the string zero without requiring email verification', function (string $query) {
    $user = User::factory()->unverified()->create();
    $this->travelTo(Carbon::parse('2026-11-24 12:00:00'));

    $this->actingAs($user)->get(route('listings.index', ['q' => $query]))->assertOk();

    $history = $user->searchHistories()->sole();
    expect($history->filters)->toBe(['q' => $query]);
    expect($history->last_searched_at->format('Y-m-d H:i:s'))->toBe('2026-11-24 12:00:00');
})->with(['Audi A4', '0']);

test('a make only search records without needing matching adverts', function () {
    $user = User::factory()->create();
    $make = Make::factory()->create();

    $this->actingAs($user)->get(route('listings.index', ['make_id' => $make->id]))->assertOk();

    expect($user->searchHistories()->sole()->filters)->toBe(['make_id' => (string) $make->id]);
});

test('guest searches never create history', function (array $filters) {
    $this->get(route('listings.index', $filters))->assertOk();

    $this->assertDatabaseCount('search_histories', 0);
})->with([
    'text only' => [['q' => 'Audi']],
    'zero price' => [['min_price' => 0]],
    'fuel and sort' => [['fuel_type' => 'petrol', 'sort' => 'price_asc']],
]);

test('empty and sort only visits do not record searches', function (array $filters) {
    $user = User::factory()->create();

    $this->actingAs($user)->followingRedirects()->get(route('listings.index', $filters))->assertOk();

    $this->assertDatabaseCount('search_histories', 0);
})->with([
    'no filters' => [[]],
    'empty and default values' => [['q' => '', 'make_id' => '', 'sort' => 'newest', 'page' => 1]],
    'sort only' => [['sort' => 'price_asc']],
]);

test('an identical search refreshes its timestamp without changing its id or creation time', function () {
    $user = User::factory()->create();
    $this->travelTo(Carbon::parse('2026-11-24 12:00:00'));
    $this->actingAs($user)->get(route('listings.index', ['q' => 'Audi A4']))->assertOk();
    $original = $user->searchHistories()->sole();
    $this->travel(5)->minutes();

    $this->get(route('listings.index', ['q' => 'Audi A4']))->assertOk();

    $this->assertDatabaseCount('search_histories', 1);
    $refreshed = $original->fresh();
    expect($refreshed->id)->toBe($original->id);
    expect($refreshed->last_searched_at->format('Y-m-d H:i:s'))->toBe('2026-11-24 12:05:00');
    expect($refreshed->created_at->format('Y-m-d H:i:s'))->toBe('2026-11-24 12:00:00');
    expect($refreshed->updated_at->format('Y-m-d H:i:s'))->toBe('2026-11-24 12:05:00');
});

test('canonical redirects do not record and only canonical validated filters are stored after following them', function () {
    $user = User::factory()->create();
    $make = Make::factory()->create();
    $models = CarModel::factory()->for($make)->count(2)->create();
    $this->travelTo(Carbon::parse('2026-11-24 12:00:00'));
    $this->actingAs($user)->get(route('listings.index', [
        'make_id' => $make->id, 'car_model_ids' => $models->modelKeys(), 'min_price' => 0, 'sort' => 'price_asc',
    ]))->assertOk();
    $original = $user->searchHistories()->sole();
    $this->travel(5)->minutes();

    $redirect = $this->get(route('listings.index', [
        'sort' => 'price_asc', 'min_price' => 0, 'make_id' => $make->id,
        'car_model_ids' => [$models[1]->id, $models[0]->id, $models[1]->id],
        'page' => 1, 'q' => '', 'ip_address' => '192.0.2.1', 'user_id' => 999999, 'tracking' => 'discard',
    ]))->assertRedirect();

    expect($original->fresh()->last_searched_at->format('Y-m-d H:i:s'))->toBe('2026-11-24 12:00:00');
    $this->get($redirect->headers->get('Location'))->assertOk();
    $this->assertDatabaseCount('search_histories', 1);
    $recorded = $user->searchHistories()->sole();
    expect($recorded->id)->toBe($original->id);
    expect($recorded->filters)->toEqual([
        'make_id' => (string) $make->id, 'car_model_ids' => $models->modelKeys(),
        'min_price' => '0', 'sort' => 'price_asc',
    ]);
    expect($recorded->last_searched_at->format('Y-m-d H:i:s'))->toBe('2026-11-24 12:05:00');
});

test('factory history and the recorder use the same fingerprint regardless of filter key order', function () {
    $user = User::factory()->create();
    $history = SearchHistory::factory()->for($user)->create([
        'filters' => ['q' => 'Audi', 'min_price' => '0'], 'last_searched_at' => '2026-11-24 11:00:00',
    ]);
    $this->travelTo(Carbon::parse('2026-11-24 12:00:00'));

    $this->actingAs($user)->get(route('listings.index', ['min_price' => 0, 'q' => 'Audi']))->assertOk();

    $this->assertDatabaseCount('search_histories', 1);
    expect($history->fresh()->last_searched_at->format('Y-m-d H:i:s'))->toBe('2026-11-24 12:00:00');
});

test('invalid catalogue filters are never recorded', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson(route('listings.index', ['fuel_type' => 'invalid']))
        ->assertUnprocessable()->assertJsonValidationErrors('fuel_type');

    $this->assertDatabaseCount('search_histories', 0);
});

test('pagination clicks neither add history nor refresh the original search', function () {
    $user = User::factory()->create();
    $model = CarModel::factory()->create();
    Listing::factory()->for($model)->for($user, 'seller')->count(13)->create([
        'status' => ListingStatus::Published, 'description' => 'Audi search sample',
    ]);
    $this->travelTo(Carbon::parse('2026-11-24 12:00:00'));
    $response = $this->actingAs($user)->get(route('listings.index', ['q' => 'Audi']))->assertOk();
    $nextUrl = $response->viewData('listings')->nextPageUrl();
    $this->travel(5)->minutes();

    $this->get($nextUrl)->assertOk();

    $this->assertDatabaseCount('search_histories', 1);
    expect($user->searchHistories()->sole()->last_searched_at->format('Y-m-d H:i:s'))->toBe('2026-11-24 12:00:00');
});

test('identical searches are independent for each user', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();

    $this->actingAs($first)->get(route('listings.index', ['q' => 'Audi A4']))->assertOk();
    $this->actingAs($second)->get(route('listings.index', ['q' => 'Audi A4']))->assertOk();

    $this->assertDatabaseCount('search_histories', 2);
    expect($first->searchHistories()->sole()->filters_hash)->toBe($second->searchHistories()->sole()->filters_hash);
});

test('the default cap keeps the fifteen latest searches and removes the oldest', function () {
    $user = User::factory()->create();
    $this->travelTo(Carbon::parse('2026-11-24 12:00:00'));
    $this->actingAs($user);

    for ($index = 0; $index < 16; $index++) {
        $this->get(route('listings.index', ['q' => 'history-'.$index]))->assertOk();
        $this->travel(1)->minutes();
    }

    $this->assertDatabaseCount('search_histories', 15);
    $this->assertDatabaseMissing('search_histories', ['user_id' => $user->id, 'filters_hash' => hash('sha256', '{"q":"history-0"}')]);
    $this->assertDatabaseHas('search_histories', ['user_id' => $user->id, 'filters_hash' => hash('sha256', '{"q":"history-15"}')]);
});

test('a configured cap prunes only the current user and breaks timestamp ties by id', function () {
    config(['marketplace.search_history.limit' => 2]);
    $user = User::factory()->create();
    $older = SearchHistory::factory()->for($user)->count(3)->create(['last_searched_at' => '2026-11-24 11:00:00']);
    $other = User::factory()->create();
    SearchHistory::factory()->for($other)->count(3)->create();
    $this->travelTo(Carbon::parse('2026-11-24 12:00:00'));

    $this->actingAs($user)->get(route('listings.index', ['q' => 'newest']))->assertOk();

    expect($user->searchHistories()->count())->toBe(2);
    expect($other->searchHistories()->count())->toBe(3);
    $this->assertModelMissing($older[0]);
    $this->assertModelMissing($older[1]);
    $this->assertModelExists($older[2]);
});

test('refreshing an older search protects it from the next cap eviction', function () {
    config(['marketplace.search_history.limit' => 2]);
    $user = User::factory()->create();
    $refreshed = SearchHistory::factory()->for($user)->create(['filters' => ['q' => 'return to this'], 'last_searched_at' => '2026-11-24 10:00:00']);
    $evicted = SearchHistory::factory()->for($user)->create(['filters' => ['q' => 'older'], 'last_searched_at' => '2026-11-24 11:00:00']);
    $this->travelTo(Carbon::parse('2026-11-24 12:00:00'));
    $this->actingAs($user)->get(route('listings.index', ['q' => 'return to this']))->assertOk();
    $this->travel(1)->minutes();

    $this->get(route('listings.index', ['q' => 'new search']))->assertOk();

    expect($user->searchHistories()->count())->toBe(2);
    $this->assertModelExists($refreshed);
    $this->assertModelMissing($evicted);
});

test('history storage failure rolls back the write reports the error and leaves the catalogue usable', function () {
    $user = User::factory()->create();
    $listing = Listing::factory()->create(['status' => ListingStatus::Published, 'description' => 'Audi advert']);
    Exceptions::fake();
    $failed = false;
    DB::listen(function (QueryExecuted $query) use (&$failed): void {
        if (! $failed && str_starts_with(strtolower(ltrim($query->sql)), 'insert') && str_contains($query->sql, 'search_histories')) {
            $failed = true;
            throw new RuntimeException('History storage unavailable.');
        }
    });

    $this->actingAs($user)->get(route('listings.index', ['q' => 'Audi']))->assertOk()
        ->assertViewHas('listings', fn ($adverts): bool => $adverts->modelKeys() === [$listing->id])
        ->assertDontSee('History storage unavailable.');

    expect($failed)->toBeTrue();
    $this->assertDatabaseCount('search_histories', 0);
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'History storage unavailable.');
});
