<?php

use App\Models\Make;
use Database\Seeders\MakeSeeder;
use Illuminate\Database\UniqueConstraintViolationException;

test('seeding makes twice keeps one row per make', function () {
    $this->seed(MakeSeeder::class);
    $originalIds = Make::orderBy('name')->pluck('id', 'name')->all();

    $this->seed(MakeSeeder::class);

    $this->assertDatabaseCount('makes', 10);

    foreach (['Volkswagen', 'Audi', 'BMW', 'Toyota', 'Škoda', 'Volvo', 'Mercedes-Benz', 'Opel', 'Ford', 'Honda'] as $name) {
        $this->assertDatabaseHas('makes', ['name' => $name, 'is_active' => true]);
    }

    expect(Make::orderBy('name')->pluck('id', 'name')->all())->toBe($originalIds);
    expect(Make::where('name', 'Škoda')->firstOrFail()->is_active)->toBeTrue();
});

test('duplicate make names are rejected by the database', function () {
    Make::factory()->create(['name' => 'Toyota']);

    expect(fn () => Make::factory()->create(['name' => 'Toyota']))
        ->toThrow(UniqueConstraintViolationException::class);
});
