<?php

use App\Enums\ListingStatus;
use App\Enums\Region;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\Make;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

test('homepage counts include published adverts only and aggregate makes in one query', function () {
    $model = CarModel::factory()->create();
    Listing::factory()->for($model)->create(['status' => ListingStatus::Published, 'region' => Region::Vilnius]);
    foreach ([ListingStatus::Draft, ListingStatus::Hidden, ListingStatus::Sold, ListingStatus::Withdrawn] as $status) {
        Listing::factory()->for($model)->create(['status' => $status, 'region' => Region::Vilnius]);
    }
    $other = Listing::factory()->create(['status' => ListingStatus::Published, 'region' => Region::Kaunas]);
    $emptyMake = Make::factory()->create();
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $this->get(route('dashboard'))->assertOk()->assertViewIs('listings.home')
        ->assertViewHas('makeCounts', fn ($counts): bool => (int) $counts->get($model->make_id) === 1
            && (int) $counts->get($other->make_id) === 1 && (int) $counts->get($emptyMake->id, 0) === 0)
        ->assertViewHas('regionCounts', fn ($counts): bool => (int) $counts->get('vilnius') === 1 && (int) $counts->get('kaunas') === 1)
        ->assertViewHas('listings', fn ($listings): bool => $listings->total() === 2);

    $makeCountQueries = array_filter($queries, fn (string $sql): bool => str_contains($sql, 'group by "make_id"'));
    expect($makeCountQueries)->toHaveCount(1);
});

test('homepage search and quick links target existing catalogue filters', function () {
    $model = CarModel::factory()->create();

    $this->get(route('dashboard'))->assertOk()
        ->assertSee('action="'.route('listings.index').'"', false)
        ->assertSee($model->name)->assertSee('Make and model')->assertSee('Advanced search')
        ->assertSee(route('listings.index', ['fuel_type' => 'electric']))
        ->assertSee(route('listings.index', ['transmission' => 'manual']))
        ->assertSee(route('listings.index', ['max_mileage' => 50000]))
        ->assertSee(route('listings.index', ['region' => 'vilnius']))
        ->assertSee(route('listings.index', ['make_id' => $model->make_id]));

    $this->get(route('listings.index'))->assertOk()->assertViewIs('listings.browse');
    $this->get(route('dashboard', ['make_id' => $model->make_id]))
        ->assertRedirect(route('listings.index', ['make_id' => $model->make_id]));
});

test('homepage latest adverts are limited and ordered newest first with a stable tie breaker', function () {
    $model = CarModel::factory()->create();
    $seller = User::factory()->create();
    $listings = Listing::factory()->for($model)->for($seller, 'seller')->count(13)
        ->create(['status' => ListingStatus::Published, 'published_at' => now()->startOfSecond()]);

    $this->get(route('dashboard'))->assertOk()
        ->assertViewHas('listings', fn ($result): bool => $result->count() === 12
            && $result->first()->id === $listings->last()->id
            && ! $result->getCollection()->contains('id', $listings->first()->id));
});

test('homepage handles an empty marketplace and escapes reference names', function () {
    $make = Make::factory()->create(['name' => '<script>unsafe()</script>']);

    $this->get(route('dashboard'))->assertOk()->assertSee('No published vehicle adverts yet.')
        ->assertSee($make->name)->assertDontSee($make->name, false)->assertSee('See all makes');
});

test('homepage favourite state is scoped to the current viewer', function () {
    $user = User::factory()->create();
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);
    $user->favoriteListings()->attach($listing);

    $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertViewHas('favoriteIds', [$listing->id]);
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertViewHas('favoriteIds', []);
});

test('homepage selector loads active references and published counts with one grouped query', function () {
    $make = Make::factory()->create(['name' => 'Audi']);
    $model = CarModel::factory()->for($make)->create(['name' => 'A4']);
    $emptyModel = CarModel::factory()->for($make)->create(['name' => 'A6']);
    CarModel::factory()->for($make)->create(['is_active' => false]);
    $inactiveMake = Make::factory()->create(['is_active' => false]);
    CarModel::factory()->for($inactiveMake)->create();
    Listing::factory()->for($model)->count(2)->create(['status' => ListingStatus::Published]);
    Listing::factory()->for($model)->create(['status' => ListingStatus::Draft]);
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $this->get(route('dashboard'))->assertOk()
        ->assertViewHas('selectorMakes', [[
            'id' => (string) $make->id, 'name' => 'Audi', 'count' => 2,
            'models' => [
                ['id' => (string) $model->id, 'name' => 'A4', 'count' => 2],
                ['id' => (string) $emptyModel->id, 'name' => 'A6', 'count' => 0],
            ],
        ]])
        ->assertSee('aria-controls="home-make-panel"', false)
        ->assertSee('Search make')->assertSee('Search model')->assertSee('Apply');

    expect(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'group by "make_id"')))->toHaveCount(1);
});

test('homepage paired ranges keep accessible labels original filter names and previous values', function () {
    $response = $this->withSession(['_old_input' => [
        'min_year' => '2015', 'max_year' => '2020', 'min_price' => '0', 'max_price' => '15000',
        'region' => 'vilnius', 'fuel_type' => 'diesel', 'transmission' => 'manual',
    ]])->get(route('dashboard'))->assertOk();
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
    $xpath = new DOMXPath($document);

    foreach ([
        'year' => ['Production year', ['min_year' => ['From year', '2015'], 'max_year' => ['To year', '2020']]],
        'price' => ['Asking price (€)', ['min_price' => ['From price (€)', '0'], 'max_price' => ['To price (€)', '15000']]],
    ] as $range => [$legend, $bounds]) {
        expect(trim($xpath->query('//fieldset[@id="home-'.$range.'-range"]/legend')->item(0)->textContent))->toBe($legend);
        expect($xpath->query('//fieldset[@id="home-'.$range.'-range"]//input')->length)->toBe(2);
        foreach ($bounds as $name => [$label, $value]) {
            $input = $document->getElementById('home-'.$name);
            expect($input->getAttribute('name'))->toBe($name);
            expect($input->getAttribute('value'))->toBe($value);
            expect($input->getAttribute('placeholder'))->toBe(str_starts_with($name, 'min_') ? 'From' : 'To');
            expect(trim($xpath->query('//label[@for="home-'.$name.'"]')->item(0)->textContent))->toBe($label);
        }
    }
    foreach (['region' => 'vilnius', 'fuel_type' => 'diesel', 'transmission' => 'manual'] as $name => $value) {
        expect($xpath->query('//select[@name="'.$name.'"]/option[@selected]')->item(0)->getAttribute('value'))->toBe($value);
    }
});
