<?php

use App\Models\CarModel;
use App\Models\Make;
use App\Models\User;
use Database\Seeders\CarModelSeeder;

test('the model seeder can run twice without duplicating or replacing reference entries', function () {
    $this->seed(CarModelSeeder::class);
    $originalIds = CarModel::orderBy('id')->pluck('id')->all();

    $this->seed(CarModelSeeder::class);

    $this->assertDatabaseCount('makes', 10);
    $this->assertDatabaseCount('car_models', 30);
    expect(CarModel::orderBy('id')->pluck('id')->all())->toBe($originalIds);

    foreach (Make::with('carModels')->get() as $make) {
        expect($make->carModels)->toHaveCount(3);
        expect($make->carModels->every(fn (CarModel $model): bool => $model->is_active))->toBeTrue();
    }

    $volkswagen = Make::where('name', 'Volkswagen')->firstOrFail();
    $this->assertDatabaseHas('car_models', ['make_id' => $volkswagen->id, 'name' => 'Golf']);
    $this->assertDatabaseCount('listings', 0);
});

test('seeding models preserves existing administrator deactivations', function () {
    $make = Make::factory()->create(['name' => 'Volkswagen', 'is_active' => false]);
    $model = CarModel::factory()->for($make)->create(['name' => 'Golf', 'is_active' => false]);

    $this->seed(CarModelSeeder::class);

    expect($make->fresh()->is_active)->toBeFalse();
    expect($model->fresh()->is_active)->toBeFalse();
    $this->assertDatabaseCount('car_models', 30);
});

test('seeded models can be selected to create a vehicle draft', function () {
    $this->seed(CarModelSeeder::class);
    $make = Make::where('name', 'Volkswagen')->firstOrFail();
    $model = $make->carModels()->where('name', 'Golf')->firstOrFail();

    $this->actingAs(User::factory()->create())->get(route('listings.create'))
        ->assertOk()->assertSee('Golf')->assertDontSee('No vehicle models are available yet.');
    $this->post(route('listings.store'), [
        'make_id' => $make->id, 'car_model_id' => $model->id,
        'production_year' => 2018, 'mileage' => 150000, 'price' => '5000',
        'fuel_type' => 'petrol', 'transmission' => 'manual', 'body_type' => 'hatchback',
        'condition' => 'used', 'description' => 'Passenger car for sale.',
        'region' => 'vilnius', 'contact_phone' => '+37060000000',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $this->assertDatabaseHas('listings', ['make_id' => $make->id, 'car_model_id' => $model->id, 'status' => 'draft']);
});
