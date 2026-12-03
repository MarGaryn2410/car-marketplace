<?php

use App\Models\CarModel;
use App\Models\Make;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;

test('car models belong to a make and are active by default', function () {
    $make = Make::factory()->create();

    $carModel = $make->carModels()->create(['name' => 'Golf']);

    expect($carModel->fresh()->is_active)->toBeTrue();
    expect($carModel->make->is($make))->toBeTrue();
    expect($make->carModels->modelKeys())->toBe([$carModel->id]);
});

test('duplicate model names within the same make are rejected', function () {
    $make = Make::factory()->create();
    CarModel::factory()->for($make)->create(['name' => 'Golf']);

    expect(fn () => CarModel::factory()->for($make)->create(['name' => 'Golf']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('different makes can have the same model name', function () {
    $firstMake = Make::factory()->create();
    $secondMake = Make::factory()->create();

    CarModel::factory()->for($firstMake)->create(['name' => 'Shared Model']);
    CarModel::factory()->for($secondMake)->create(['name' => 'Shared Model']);

    $this->assertDatabaseHas('car_models', ['make_id' => $firstMake->id, 'name' => 'Shared Model']);
    $this->assertDatabaseHas('car_models', ['make_id' => $secondMake->id, 'name' => 'Shared Model']);
});

test('car models cannot reference a missing make', function () {
    $make = Make::factory()->create();
    $make->delete();

    expect(fn () => CarModel::factory()->create(['make_id' => $make->id]))
        ->toThrow(QueryException::class);
});

test('a make cannot be deleted while it has car models', function () {
    $carModel = CarModel::factory()->create();
    $make = $carModel->make;

    expect(fn () => $make->delete())->toThrow(QueryException::class);

    $this->assertModelExists($make);
    $this->assertModelExists($carModel);
});
