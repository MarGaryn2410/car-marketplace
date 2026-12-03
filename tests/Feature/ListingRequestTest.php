<?php

use App\Http\Requests\StoreListingRequest;
use App\Http\Requests\UpdateListingRequest;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\Make;
use App\Models\User;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::post('/_test/listing-validation', fn (StoreListingRequest $request): array => $request->validated());
    Route::put('/_test/listing-validation/{listing}', fn (UpdateListingRequest $request, Listing $listing): array => $request->validated())
        ->middleware(SubstituteBindings::class);
});

/**
 * @return array<string, mixed>
 */
function validListingInput(CarModel $carModel): array
{
    return [
        'make_id' => $carModel->make_id,
        'car_model_id' => $carModel->id,
        'production_year' => 2018,
        'mileage' => 150000,
        'price_cents' => 1299950,
        'fuel_type' => 'petrol',
        'transmission' => 'manual',
        'body_type' => 'hatchback',
        'condition' => 'used',
        'description' => 'A used passenger car offered for sale in Lithuania.',
        'region' => 'vilnius',
        'contact_phone' => '+37060000000',
    ];
}

test('verified sellers can submit valid listing fields with normalized VIN and phone', function () {
    $user = User::factory()->create();
    $input = validListingInput(CarModel::factory()->create());
    $input['vin'] = ' wvwzzz1kz8w000001 ';
    $input['contact_phone'] = '+370 (600) 00-000';

    $this->actingAs($user)->postJson('/_test/listing-validation', $input)
        ->assertOk()
        ->assertJsonPath('vin', 'WVWZZZ1KZ8W000001')
        ->assertJsonPath('contact_phone', '+37060000000');

    $this->assertDatabaseCount('listings', 0);
});

test('listing creation validation rejects guests and unverified users', function (bool $authenticated) {
    $input = validListingInput(CarModel::factory()->create());

    if ($authenticated) {
        $this->actingAs(User::factory()->unverified()->create());
    }

    $this->postJson('/_test/listing-validation', $input)->assertForbidden();
})->with(['guest' => false, 'unverified' => true]);

test('listing forms reject invalid field values', function (string $field, mixed $value) {
    $user = User::factory()->create();
    $input = validListingInput(CarModel::factory()->create());
    $input[$field] = $value;

    $this->actingAs($user)->postJson('/_test/listing-validation', $input)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    $this->assertDatabaseCount('listings', 0);
})->with([
    'negative mileage' => ['mileage', -1],
    'fractional mileage' => ['mileage', 12.5],
    'mileage overflow' => ['mileage', 4294967296],
    'zero price' => ['price_cents', 0],
    'negative price' => ['price_cents', -1],
    'fractional cents' => ['price_cents', 100.5],
    'price limit' => ['price_cents', 1000000001],
    'future production year' => ['production_year', 9999],
    'production year too early' => ['production_year', 1899],
    'zero engine power' => ['engine_power_kw', 0],
    'engine power overflow' => ['engine_power_kw', 65536],
    'zero engine capacity' => ['engine_capacity_cc', 0],
    'engine capacity overflow' => ['engine_capacity_cc', 4294967296],
    'description too long' => ['description', str_repeat('a', 20001)],
    'phone without international prefix' => ['contact_phone', '060000000'],
    'malformed VIN' => ['vin', 'NOT-A-VALID-VIN'],
    'invalid inspection date' => ['technical_inspection_valid_until', '2026-02-30'],
    'missing make' => ['make_id', 999999],
    'missing model' => ['car_model_id', 999999],
    'malformed make' => ['make_id', ['invalid']],
    'malformed model' => ['car_model_id', ['invalid']],
    'forged seller' => ['seller_id', 999999],
    'custom slug' => ['slug', 'custom-slug'],
    'publication status' => ['status', 'published'],
    'publication date' => ['published_at', '2026-11-07 12:00:00'],
    'price history date' => ['price_changed_at', '2026-11-07 12:00:00'],
]);

test('unknown vehicle enum input receives a helpful validation message', function (string $field, string $message) {
    $input = validListingInput(CarModel::factory()->create());
    $input[$field] = 'unknown';

    $this->actingAs(User::factory()->create())->postJson('/_test/listing-validation', $input)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field)
        ->assertJsonPath('errors.'.$field.'.0', $message);
})->with([
    ['fuel_type', 'Choose a valid fuel type.'],
    ['transmission', 'Choose a valid transmission.'],
    ['body_type', 'Choose a valid body type.'],
    ['condition', 'Choose a valid vehicle condition.'],
    ['region', 'Choose a valid Lithuanian county.'],
]);

test('listing forms require core vehicle and contact fields', function () {
    $this->actingAs(User::factory()->create())->postJson('/_test/listing-validation', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'make_id', 'car_model_id', 'production_year', 'mileage', 'price_cents',
            'fuel_type', 'transmission', 'body_type', 'condition', 'description', 'region', 'contact_phone',
        ]);
});

test('listing forms reject a model that belongs to a different make', function () {
    $input = validListingInput(CarModel::factory()->create());
    $input['make_id'] = Make::factory()->create()->id;

    $this->actingAs(User::factory()->create())->postJson('/_test/listing-validation', $input)
        ->assertUnprocessable()->assertJsonValidationErrors('car_model_id');
});

test('new listings cannot select inactive reference entries', function (string $reference) {
    $carModel = CarModel::factory()->create();
    $record = $reference === 'make' ? $carModel->make : $carModel;
    $record->update(['is_active' => false]);

    $this->actingAs(User::factory()->create())
        ->postJson('/_test/listing-validation', validListingInput($carModel))
        ->assertUnprocessable()->assertJsonValidationErrors($reference === 'make' ? 'make_id' : 'car_model_id');
})->with(['make', 'model']);

test('owners can retain existing inactive references when editing', function () {
    $listing = Listing::factory()->create();
    $listing->make->update(['is_active' => false]);
    $listing->carModel->update(['is_active' => false]);

    $this->actingAs($listing->seller)
        ->putJson('/_test/listing-validation/'.$listing->id, validListingInput($listing->carModel))
        ->assertOk();
});

test('listing updates reject another seller', function () {
    $listing = Listing::factory()->create();

    $this->actingAs(User::factory()->create())
        ->putJson('/_test/listing-validation/'.$listing->id, validListingInput($listing->carModel))
        ->assertForbidden();
});

test('electric listings reject combustion engine capacity', function () {
    $input = validListingInput(CarModel::factory()->create());
    $input['fuel_type'] = 'electric';
    $input['engine_capacity_cc'] = 2000;

    $this->actingAs(User::factory()->create())->postJson('/_test/listing-validation', $input)
        ->assertUnprocessable()->assertJsonValidationErrors('engine_capacity_cc');
});

test('electric listings allow unknown capacity and expired inspection dates', function () {
    $input = validListingInput(CarModel::factory()->create());
    $input['fuel_type'] = 'electric';
    $input['engine_capacity_cc'] = null;
    $input['technical_inspection_valid_until'] = '2020-01-01';

    $this->actingAs(User::factory()->create())->postJson('/_test/listing-validation', $input)->assertOk();
});
