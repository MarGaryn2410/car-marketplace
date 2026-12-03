<?php

use App\Enums\ListingStatus;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\Make;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

function modelPickerPage(string $html): DOMDocument
{
    $document = new DOMDocument;
    @$document->loadHTML($html);

    return $document;
}

test('the homepage submits model arrays and provides make links without JavaScript', function () {
    $models = CarModel::factory()->count(2)->create();

    $response = $this->get(route('dashboard'))->assertOk()
        ->assertSee('Select all models')->assertSee('Select up to 10 models.')
        ->assertDontSee('name="car_model_id"', false);

    $document = modelPickerPage($response->getContent());
    $xpath = new DOMXPath($document);
    $inputs = $xpath->query('//form[@aria-label="Find a car"]//input[@type="checkbox" and @name="car_model_ids[]"]');
    expect($inputs->length)->toBe(2);
    foreach ($inputs as $input) {
        expect($input->hasAttribute('disabled'))->toBeTrue();
    }

    $fallbackLinks = $xpath->query('//nav[@aria-label="Choose make without JavaScript"]/a');
    $targets = [];
    foreach ($fallbackLinks as $link) {
        $targets[] = $link->getAttribute('href');
    }
    expect($targets)->toContain(route('listings.index', ['make_id' => $models[0]->make_id]));
});

test('the homepage restores valid model arrays from old input and escapes reference names', function () {
    $make = Make::factory()->create(['name' => '<script>make()</script>']);
    $first = CarModel::factory()->for($make)->create(['name' => '<script>model()</script>']);
    $second = CarModel::factory()->for($make)->create();
    $foreign = CarModel::factory()->create();

    $response = $this->withSession(['_old_input' => [
        'make_id' => (string) $make->id, 'car_model_ids' => [(string) $first->id, (string) $second->id, (string) $foreign->id],
    ]])->get(route('dashboard'))->assertOk()
        ->assertSee($make->name)->assertDontSee($make->name, false)
        ->assertSee($first->name)->assertDontSee($first->name, false);

    $document = modelPickerPage($response->getContent());
    expect($document->getElementById('home-make-model-'.$first->id)->hasAttribute('checked'))->toBeTrue();
    expect($document->getElementById('home-make-model-'.$second->id)->hasAttribute('checked'))->toBeTrue();
    expect($document->getElementById('home-make-model-'.$foreign->id)->hasAttribute('checked'))->toBeFalse();
    expect($document->getElementById('home-make-model-'.$foreign->id)->hasAttribute('disabled'))->toBeTrue();
});

test('the catalogue checks selected models and disables other makes in the server rendered form', function () {
    $make = Make::factory()->create();
    $models = CarModel::factory()->for($make)->count(3)->create();
    $foreign = CarModel::factory()->create();

    $response = $this->get(route('listings.index', [
        'make_id' => $make->id, 'car_model_ids' => [$models[0]->id, $models[1]->id],
    ]))->assertOk()->assertDontSee('name="car_model_id"', false);

    $document = modelPickerPage($response->getContent());
    foreach ([$models[0], $models[1]] as $model) {
        $input = $document->getElementById('make_id-model-'.$model->id);
        expect($input->getAttribute('name'))->toBe('car_model_ids[]');
        expect($input->hasAttribute('checked'))->toBeTrue();
        expect($input->hasAttribute('disabled'))->toBeFalse();
    }
    expect($document->getElementById('make_id-model-'.$models[2]->id)->hasAttribute('checked'))->toBeFalse();
    expect($document->getElementById('make_id-model-'.$foreign->id)->hasAttribute('disabled'))->toBeTrue();
    $xpath = new DOMXPath($document);
    expect($document->getElementById('make_id-select-all')->hasAttribute('disabled'))->toBeFalse();
    expect($xpath->query('//form[@id="catalogue-filter-form"]')->length)->toBe(1);
    expect($xpath->query('//section[@id="make_id-panel"]')->length)->toBe(1);
    expect($document->getElementById('make_id-panel')->getAttribute('aria-modal'))->toBe('false');
    expect($document->getElementById('make_id-trigger')->getAttribute('aria-controls'))->toBe('make_id-panel');
    $sidebarClasses = preg_split('/\s+/', $document->getElementById('catalogue-filters')->getAttribute('class'));
    expect($sidebarClasses)->not->toContain('hidden', 'fixed');
});

test('model chips remove only their model preserve other filters and reset pagination', function () {
    $make = Make::factory()->create();
    $first = CarModel::factory()->for($make)->create(['name' => 'A4']);
    $second = CarModel::factory()->for($make)->create(['name' => 'A6']);
    CarModel::factory()->for($make)->create(['name' => 'A8']);

    $response = $this->get(route('listings.index', [
        'make_id' => $make->id, 'car_model_ids' => [$first->id, $second->id],
        'max_price' => 15000, 'fuel_type' => 'diesel', 'sort' => 'price_asc', 'page' => 2,
    ]))->assertOk()->assertSee('aria-label="Remove Model: A4"', false)
        ->assertSee('aria-label="Remove Model: A6"', false)
        ->assertDontSee('aria-label="Remove Model: A8"', false);

    $targets = [];
    foreach (modelPickerPage($response->getContent())->getElementsByTagName('a') as $link) {
        if (str_starts_with($link->getAttribute('aria-label'), 'Remove Model: ')) {
            $targets[$link->getAttribute('aria-label')] = $link->getAttribute('href');
        }
    }
    expect($targets)->toHaveCount(2);
    foreach (['Remove Model: A4' => $second->id, 'Remove Model: A6' => $first->id] as $label => $remainingId) {
        parse_str(parse_url($targets[$label], PHP_URL_QUERY), $filters);
        expect($filters)->toEqual([
            'make_id' => (string) $make->id, 'car_model_ids' => [(string) $remainingId],
            'max_price' => '15000', 'fuel_type' => 'diesel', 'sort' => 'price_asc',
        ]);
    }

    $singleResponse = $this->get($targets['Remove Model: A4'])->assertOk()
        ->assertViewHas('filters', fn (array $filters): bool => $filters['car_model_ids'] === [$second->id]);
    $lastTarget = null;
    foreach (modelPickerPage($singleResponse->getContent())->getElementsByTagName('a') as $link) {
        if ($link->getAttribute('aria-label') === 'Remove Model: A6') {
            $lastTarget = $link->getAttribute('href');
        }
    }
    expect($lastTarget)->toBeString();
    $this->get($lastTarget)->assertOk()->assertViewHas('filters', fn (array $filters): bool => ! isset($filters['car_model_ids'])
        && (int) $filters['make_id'] === $make->id && (int) $filters['max_price'] === 15000);
});

test('select all is disabled when a make has more than ten models', function () {
    $make = Make::factory()->create();
    $models = CarModel::factory()->for($make)->count(11)->create();

    $response = $this->get(route('listings.index', [
        'make_id' => $make->id, 'car_model_ids' => $models->take(10)->modelKeys(),
    ]))->assertOk()->assertSee('This make has more than 10 models. Choose up to 10 individually.');

    $xpath = new DOMXPath(modelPickerPage($response->getContent()));
    $checkbox = modelPickerPage($response->getContent())->getElementById('make_id-select-all');
    expect($checkbox->hasAttribute('disabled'))->toBeTrue();
    expect($xpath->query('//input[@name="car_model_ids[]" and @checked]')->length)->toBe(10);
});

test('make links without JavaScript clear selected models and pagination but retain other filters', function () {
    $model = CarModel::factory()->create();
    $otherMake = Make::factory()->create();

    $response = $this->get(route('listings.index', [
        'make_id' => $model->make_id, 'car_model_ids' => [$model->id],
        'max_price' => 15000, 'sort' => 'price_asc', 'page' => 2,
    ]))->assertOk();

    $xpath = new DOMXPath(modelPickerPage($response->getContent()));
    $target = null;
    foreach ($xpath->query('//nav[@aria-label="Choose make without JavaScript"]/a') as $link) {
        parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY) ?? '', $filters);
        if (($filters['make_id'] ?? null) === (string) $otherMake->id) {
            $target = $link->getAttribute('href');
            expect($filters)->toEqual(['make_id' => (string) $otherMake->id, 'max_price' => '15000', 'sort' => 'price_asc']);
        }
    }
    expect($target)->toBeString();
    $this->get($target)->assertOk()->assertViewHas('filters', fn (array $filters): bool => ! array_key_exists('car_model_ids', $filters) && ! array_key_exists('page', $filters)
        && (int) $filters['make_id'] === $otherMake->id);
});

test('a make without models shows a useful empty state', function () {
    $make = Make::factory()->create();

    $response = $this->get(route('listings.index', ['make_id' => $make->id]))->assertOk();

    $xpath = new DOMXPath(modelPickerPage($response->getContent()));
    $emptyState = $xpath->query('//p[normalize-space(.)="No models are available for this make."]')->item(0);
    expect($emptyState->hasAttribute('x-cloak'))->toBeFalse();
    expect($xpath->query('//input[@name="car_model_ids[]"]')->length)->toBe(0);
});

test('catalogue selector counts published adverts across all filters in one grouped query', function () {
    $make = Make::factory()->create();
    $model = CarModel::factory()->for($make)->create();
    $other = CarModel::factory()->create();
    Listing::factory()->for($model)->count(2)->create(['status' => ListingStatus::Published, 'production_year' => 2020]);
    Listing::factory()->for($model)->create(['status' => ListingStatus::Draft]);
    Listing::factory()->for($other)->create(['status' => ListingStatus::Published, 'production_year' => 2010]);
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $this->get(route('listings.index', ['make_id' => $make->id, 'min_year' => 2020]))->assertOk()
        ->assertViewHas('selectorMakes', function (array $options) use ($make, $model, $other): bool {
            $chosen = collect($options)->firstWhere('id', (string) $make->id);
            $otherMake = collect($options)->firstWhere('id', (string) $other->make_id);

            return $chosen['count'] === 2 && $chosen['models'] === [
                ['id' => (string) $model->id, 'name' => $model->name, 'count' => 2],
            ] && $otherMake['count'] === 1;
        });

    expect(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'group by "make_id"')))->toHaveCount(1);
});

test('catalogue selector preserves currently filtered inactive references without offering unrelated inactive entries', function () {
    $make = Make::factory()->create(['is_active' => false]);
    $model = CarModel::factory()->for($make)->create(['is_active' => false]);
    $otherInactive = CarModel::factory()->for($make)->create(['is_active' => false]);

    $this->get(route('listings.index', ['make_id' => $make->id, 'car_model_ids' => [$model->id]]))->assertOk()
        ->assertViewHas('selectorMakes', fn (array $options): bool => count($options) === 1
            && $options[0]['id'] === (string) $make->id
            && array_column($options[0]['models'], 'id') === [(string) $model->id])
        ->assertViewHas('selectorModelReferences', fn ($models): bool => ! $models->contains('id', $otherInactive->id))
        ->assertSee('aria-label="Remove Model: '.$model->name.'"', false);
});
