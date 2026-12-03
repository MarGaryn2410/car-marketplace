<?php

use App\Models\CarModel;
use App\Models\Make;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MakeSeeder;

test('default seeding is repeatable and creates reference data without accounts or adverts', function () {
    $this->seed(DatabaseSeeder::class);
    $makeIds = Make::orderBy('id')->pluck('id')->all();
    $modelIds = CarModel::orderBy('id')->pluck('id')->all();

    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('makes', 10);
    $this->assertDatabaseCount('car_models', 30);
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('listings', 0);
    expect(Make::orderBy('id')->pluck('id')->all())->toBe($makeIds);
    expect(CarModel::orderBy('id')->pluck('id')->all())->toBe($modelIds);
});

test('rerunning reference seeders preserves administrator deactivations', function () {
    $make = Make::factory()->create(['name' => 'Volkswagen', 'is_active' => false]);
    $model = CarModel::factory()->for($make)->create(['name' => 'Golf', 'is_active' => false]);

    $this->seed(MakeSeeder::class);
    $this->seed(MakeSeeder::class);
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect($make->fresh()->is_active)->toBeFalse();
    expect($model->fresh()->is_active)->toBeFalse();
    $this->assertDatabaseCount('makes', 10);
    $this->assertDatabaseCount('car_models', 30);
});

test('reference seeding does not delete or change existing accounts', function () {
    $user = User::factory()->create(['email' => 'test@example.com']);
    $attributes = $user->fresh()->getAttributes();

    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('users', 1);
    expect($user->fresh()->getAttributes())->toBe($attributes);
});
