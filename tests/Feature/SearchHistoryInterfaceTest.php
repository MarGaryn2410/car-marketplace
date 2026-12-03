<?php

use App\Models\CarModel;
use App\Models\Make;
use App\Models\SearchHistory;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

test('guests cannot use search history endpoints', function (string $method, string $routeName) {
    $history = SearchHistory::factory()->create();
    $parameters = in_array($routeName, ['search-histories.rerun', 'search-histories.destroy'], true) ? $history : [];

    $this->{$method}(route($routeName, $parameters), $method === 'delete' ? ['confirmation' => '1'] : [])
        ->assertRedirect(route('login'));

    $this->assertModelExists($history);
})->with([
    ['get', 'search-histories.index'], ['get', 'search-histories.confirm-clear'],
    ['get', 'search-histories.rerun'], ['delete', 'search-histories.destroy'], ['delete', 'search-histories.clear'],
]);

test('my searches lists only the current users history in latest first order without refreshing it', function () {
    $user = User::factory()->unverified()->create();
    $older = SearchHistory::factory()->for($user)->create(['filters' => ['q' => 'older private query'], 'last_searched_at' => '2026-11-24 12:00:00']);
    $newer = SearchHistory::factory()->for($user)->create(['last_searched_at' => '2026-11-24 13:00:00']);
    $tie = SearchHistory::factory()->for($user)->create(['last_searched_at' => '2026-11-24 13:00:00']);
    $other = SearchHistory::factory()->create(['filters' => ['q' => 'another persons private query']]);

    $this->actingAs($user)->get(route('search-histories.index'))->assertOk()
        ->assertViewHas('entries', fn ($entries): bool => $entries->pluck('history.id')->all() === [$tie->id, $newer->id, $older->id])
        ->assertSee('My searches')->assertSee('Last used')->assertDontSee($other->filters['q']);

    expect($older->fresh()->last_searched_at->format('Y-m-d H:i:s'))->toBe('2026-11-24 12:00:00');
});

test('other users and administrators cannot rerun or delete private searches', function (bool $administrator, string $method, string $routeName) {
    $history = SearchHistory::factory()->create(['filters' => ['q' => 'private owner criteria']]);
    $visitor = User::factory()->create(['is_admin' => $administrator]);

    $this->actingAs($visitor)->{$method}(route($routeName, $history))->assertNotFound()
        ->assertDontSee('private owner criteria');

    $this->assertModelExists($history);
})->with([
    [false, 'get', 'search-histories.rerun'], [true, 'get', 'search-histories.rerun'],
    [false, 'delete', 'search-histories.destroy'], [true, 'delete', 'search-histories.destroy'],
]);

test('deleting a search returns to my searches so it is not immediately recorded again', function () {
    $owned = SearchHistory::factory()->create(['filters' => ['q' => 'Audi']]);
    $other = SearchHistory::factory()->create();

    $response = $this->actingAs($owned->user)->from(route('listings.index', ['q' => 'Audi']))
        ->delete(route('search-histories.destroy', $owned))->assertRedirect(route('search-histories.index'));
    $this->get($response->headers->get('Location'))->assertOk()->assertSee('No recent searches yet.');

    $this->assertModelMissing($owned);
    $this->assertModelExists($other);
});

test('clear all requires explicit confirmation and deletes only the current users history', function () {
    $user = User::factory()->create();
    $owned = SearchHistory::factory()->for($user)->count(2)->create();
    $other = SearchHistory::factory()->create();

    $this->actingAs($user)->deleteJson(route('search-histories.clear'))->assertUnprocessable()
        ->assertJsonValidationErrors('confirmation');
    $this->assertDatabaseCount('search_histories', 3);
    $this->delete(route('search-histories.clear'), ['confirmation' => '1', 'user_id' => $other->user_id])
        ->assertRedirect(route('search-histories.index'));

    foreach ($owned as $history) {
        $this->assertModelMissing($history);
    }
    $this->assertModelExists($other);
});

test('clear all has a non destructive confirmation page with a CSRF protected delete form', function () {
    $history = SearchHistory::factory()->create();

    $this->actingAs($history->user)->get(route('search-histories.confirm-clear'))->assertOk()
        ->assertSee('Clear all search history?')->assertSee('Cancel')
        ->assertSee('action="'.route('search-histories.clear').'"', false)
        ->assertSee('name="_token"', false)->assertSee('name="_method" value="DELETE"', false)
        ->assertSee('name="confirmation" value="1"', false);

    $this->assertModelExists($history);
});

test('search again restores filters and the catalogue recorder refreshes the existing history', function () {
    $this->travelTo(Carbon::parse('2026-11-24 12:00:00'));
    $history = SearchHistory::factory()->create([
        'filters' => ['q' => 'Audi A4', 'max_price' => '15000', 'sort' => 'price_asc'],
        'last_searched_at' => '2026-11-24 11:00:00',
    ]);

    $redirect = $this->actingAs($history->user)->get(route('search-histories.rerun', $history))->assertRedirect();
    parse_str(parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $filters);

    expect($filters)->toEqual(['q' => 'Audi A4', 'max_price' => '15000', 'sort' => 'price_asc']);
    $this->get($redirect->headers->get('Location'))->assertOk();
    $this->assertDatabaseCount('search_histories', 1);
    expect($history->fresh()->last_searched_at->format('Y-m-d H:i:s'))->toBe('2026-11-24 12:00:00');
});

test('search summaries are readable and reference lookups are batched instead of per history', function () {
    $user = User::factory()->create();
    $make = Make::factory()->create(['name' => 'Audi']);
    $first = CarModel::factory()->for($make)->create(['name' => 'A4']);
    $second = CarModel::factory()->for($make)->create(['name' => 'A6']);
    $filters = ['make_id' => (string) $make->id, 'car_model_ids' => [$first->id, $second->id], 'min_year' => '2015', 'max_year' => '2020', 'max_price' => '15000'];
    SearchHistory::factory()->for($user)->create(['filters' => $filters]);
    for ($index = 0; $index < 4; $index++) {
        SearchHistory::factory()->for($user)->create(['filters' => $filters + ['q' => 'batch-'.$index]]);
    }
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $this->actingAs($user)->get(route('search-histories.index'))->assertOk()
        ->assertSee('Audi A4, A6 · 2015–2020 · up to €15 000');

    expect(array_filter($queries, fn (string $query): bool => str_contains($query, 'from "makes"')))->toHaveCount(1);
    expect(array_filter($queries, fn (string $query): bool => str_contains($query, 'from "car_models"')))->toHaveCount(1);
});

test('deleted make and model references are marked and omitted when rerunning', function (bool $keepYear) {
    $model = CarModel::factory()->create();
    $filters = ['make_id' => (string) $model->make_id, 'car_model_ids' => [$model->id]];
    if ($keepYear) {
        $filters['min_year'] = '2015';
    }
    $history = SearchHistory::factory()->create(['filters' => $filters]);
    $make = $model->make;
    $model->delete();
    $make->delete();

    $this->actingAs($history->user)->get(route('search-histories.index'))->assertOk()
        ->assertSee('Unavailable make')->assertSee('Unavailable model')->assertSee('omitted when searching again');
    $redirect = $this->get(route('search-histories.rerun', $history))
        ->assertRedirect(route('listings.index', $keepYear ? ['min_year' => '2015'] : []));
    $this->get($redirect->headers->get('Location'))->assertOk();

    expect($history->fresh()->filters)->toBe($filters);
})->with([true, false]);

test('missing models are skipped while surviving models remain selected', function () {
    $make = Make::factory()->create();
    $models = CarModel::factory()->for($make)->count(2)->create();
    $history = SearchHistory::factory()->create([
        'filters' => ['make_id' => (string) $make->id, 'car_model_ids' => $models->modelKeys()],
    ]);
    $models[1]->delete();

    $this->actingAs($history->user)->get(route('search-histories.index'))->assertOk()->assertSee('Unavailable model');
    $redirect = $this->get(route('search-histories.rerun', $history))->assertRedirect();
    parse_str(parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $filters);

    expect($filters)->toEqual(['make_id' => (string) $make->id, 'car_model_ids' => [(string) $models[0]->id]]);
    $this->get($redirect->headers->get('Location'))->assertOk();
});

test('history text is escaped instead of rendered as HTML', function () {
    $make = Make::factory()->create(['name' => '<script>make()</script>']);
    $model = CarModel::factory()->for($make)->create(['name' => '<script>model()</script>']);
    $query = '<script>query()</script>';
    $history = SearchHistory::factory()->create([
        'filters' => ['q' => $query, 'make_id' => (string) $make->id, 'car_model_ids' => [$model->id]],
    ]);

    $this->actingAs($history->user)->get(route('search-histories.index'))->assertOk()
        ->assertSee($make->name)->assertDontSee($make->name, false)
        ->assertSee($model->name)->assertDontSee($model->name, false)
        ->assertSee($query)->assertDontSee($query, false);
});

test('catalogue recent searches and account links are private and limited to three latest entries', function () {
    $user = User::factory()->create();
    $owned = [];
    for ($index = 0; $index < 4; $index++) {
        $owned[] = SearchHistory::factory()->for($user)->create([
            'filters' => ['q' => 'my-search-'.$index], 'last_searched_at' => '2026-11-24 1'.$index.':00:00',
        ]);
    }
    $other = SearchHistory::factory()->create(['filters' => ['q' => 'someone else secret search']]);

    $this->get(route('listings.index'))->assertOk()->assertDontSee('My searches')->assertDontSee('Recent searches')
        ->assertDontSee('my-search-3')->assertDontSee($other->filters['q']);
    $this->actingAs($user)->get(route('listings.index'))->assertOk()->assertSee('My searches')->assertSee('Recent searches')
        ->assertViewHas('recentSearchEntries', fn ($entries): bool => $entries->pluck('history.id')->all() === [$owned[3]->id, $owned[2]->id, $owned[1]->id])
        ->assertDontSee('my-search-0')->assertDontSee($other->filters['q']);
});

test('my searches shows a clear empty state', function () {
    $this->actingAs(User::factory()->create())->get(route('search-histories.index'))->assertOk()
        ->assertSee('No recent searches yet.')->assertSee('Browse cars')
        ->assertDontSee('href="'.route('search-histories.confirm-clear').'"', false);
});

test('my searches explains privacy and the configured entry limit even without history', function () {
    config(['marketplace.search_history.limit' => 7]);

    $this->actingAs(User::factory()->create())->get(route('search-histories.index'))
        ->assertSee('Your search privacy')
        ->assertSee('Guest searches are not recorded.')
        ->assertSee('including any search text')
        ->assertSee('it does not encrypt or hide the filters')
        ->assertSee('does not store your IP address or other request data')
        ->assertSee('up to 7 recent distinct searches')
        ->assertSee('there is no time-based expiry')
        ->assertSee('Completing account deletion also removes your search history.');
});
