<?php

use App\Enums\ListingStatus;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\Make;
use App\Models\User;

test('reference management requires a verified administrator', function (string $role) {
    $model = CarModel::factory()->create(['name' => 'Original']);
    $make = $model->make;
    if ($role !== 'guest') {
        $user = $role === 'unverified admin'
            ? User::factory()->unverified()->create(['is_admin' => true])
            : User::factory()->create();
        $this->actingAs($user);
    }

    $endpoints = [
        ['get', route('admin.makes.index'), []],
        ['get', route('admin.makes.edit', $make), []],
        ['post', route('admin.makes.store'), ['name' => 'New make', 'is_active' => true]],
        ['put', route('admin.makes.update', $make), ['name' => 'Changed', 'is_active' => false]],
        ['get', route('admin.models.create', $make), []],
        ['get', route('admin.models.edit', [$make, $model]), []],
        ['post', route('admin.models.store', $make), ['name' => 'New model', 'is_active' => true]],
        ['put', route('admin.models.update', [$make, $model]), ['name' => 'Changed', 'is_active' => false]],
    ];

    foreach ($endpoints as [$method, $url, $data]) {
        $response = $this->{$method}($url, $data);
        match ($role) {
            'guest' => $response->assertRedirect(route('login')),
            'seller' => $response->assertForbidden(),
            'unverified admin' => $response->assertRedirect(route('verification.notice')),
        };
    }

    $this->assertDatabaseCount('makes', 1);
    $this->assertDatabaseCount('car_models', 1);
    expect($make->fresh()->name)->toBe($make->name);
    expect($model->fresh()->name)->toBe('Original');
})->with(['guest', 'seller', 'unverified admin']);

test('administrators can add makes and models with trimmed names', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->post(route('admin.makes.store'), ['name' => '  Škoda  ', 'is_active' => '1'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $make = Make::sole();
    expect($make->name)->toBe('Škoda');

    $this->post(route('admin.models.store', $make), ['name' => '  Octavia  ', 'is_active' => '0'])
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.makes.edit', $make));

    $this->assertDatabaseHas('car_models', ['make_id' => $make->id, 'name' => 'Octavia', 'is_active' => false]);
});

test('reference pages render escaped names and paginate entries', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $make = Make::factory()->create(['name' => '<script>bad()</script>']);
    $model = CarModel::factory()->for($make)->create(['name' => '<b>Model</b>']);

    $this->actingAs($admin)->get(route('admin.makes.index'))->assertOk()
        ->assertSee($make->name)->assertDontSee($make->name, false)
        ->assertViewHas('makes', fn ($makes): bool => $makes->perPage() === 20);
    $this->get(route('admin.makes.edit', $make))->assertOk()
        ->assertSee($model->name)->assertDontSee($model->name, false)
        ->assertViewHas('carModels', fn ($models): bool => $models->perPage() === 20);
    $this->get(route('admin.models.create', $make))->assertOk()->assertSee('Add model');
    $this->get(route('admin.models.edit', [$make, $model]))->assertOk()->assertSee('Save model');
});

test('renaming and deactivation preserve adverts slugs and model settings', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);
    $make = $listing->make;
    $model = $listing->carModel;
    $inactiveModel = CarModel::factory()->for($make)->create(['is_active' => false]);
    $slug = $listing->slug;

    $this->actingAs($admin)->put(route('admin.makes.update', $make), ['name' => 'Renamed make', 'is_active' => false])
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.makes.edit', $make));
    expect($model->fresh()->is_active)->toBeTrue();
    $this->put(route('admin.models.update', [$make, $model]), ['name' => 'Renamed model', 'is_active' => false])
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.makes.edit', $make));
    $this->put(route('admin.makes.update', $make), ['name' => 'Renamed make', 'is_active' => true])
        ->assertSessionHasNoErrors();

    expect($make->fresh()->name)->toBe('Renamed make');
    expect($model->fresh()->name)->toBe('Renamed model');
    expect($model->fresh()->is_active)->toBeFalse();
    expect($inactiveModel->fresh()->is_active)->toBeFalse();
    expect($listing->fresh()->slug)->toBe($slug);
    expect($listing->fresh()->status)->toBe(ListingStatus::Published);
    $this->assertDatabaseHas('listings', ['id' => $listing->id, 'make_id' => $make->id, 'car_model_id' => $model->id]);

    $this->put(route('admin.models.update', [$make, $model]), ['name' => 'Renamed model', 'is_active' => true])
        ->assertSessionHasNoErrors();

    expect($model->fresh()->is_active)->toBeTrue();
    expect($inactiveModel->fresh()->is_active)->toBeFalse();
});

test('makes reject duplicate names on creation and rename', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $existing = Make::factory()->create(['name' => 'Toyota']);
    $other = Make::factory()->create(['name' => 'Honda']);

    $this->actingAs($admin)->post(route('admin.makes.store'), ['name' => ' Toyota ', 'is_active' => true])
        ->assertSessionHasErrors(['name' => 'The name has already been taken.']);
    $this->put(route('admin.makes.update', $other), ['name' => 'Toyota', 'is_active' => true])
        ->assertSessionHasErrors('name');
    $this->put(route('admin.makes.update', $existing), ['name' => 'Toyota', 'is_active' => false])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount('makes', 2);
    expect($other->fresh()->name)->toBe('Honda');
});

test('model names are unique within their make on creation and rename', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $model = CarModel::factory()->create(['name' => 'Shared name']);
    $other = CarModel::factory()->for($model->make)->create(['name' => 'Different']);
    $otherMake = Make::factory()->create();

    $this->actingAs($admin)->post(route('admin.models.store', $model->make), ['name' => 'Shared name', 'is_active' => true])
        ->assertSessionHasErrors(['name' => 'The name has already been taken.']);
    $this->put(route('admin.models.update', [$model->make, $other]), ['name' => 'Shared name', 'is_active' => true])
        ->assertSessionHasErrors('name');
    $this->put(route('admin.models.update', [$model->make, $model]), ['name' => 'Shared name', 'is_active' => false])
        ->assertSessionHasNoErrors();
    $this->post(route('admin.models.store', $otherMake), ['name' => 'Shared name', 'is_active' => true])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount('car_models', 3);
    expect($other->fresh()->name)->toBe('Different');
});

test('model management rejects another makes model and parent reassignment', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $model = CarModel::factory()->create();
    $otherMake = Make::factory()->create();

    $this->actingAs($admin)->get(route('admin.models.edit', [$otherMake, $model]))->assertNotFound();
    $this->put(route('admin.models.update', [$otherMake, $model]), ['name' => 'Changed', 'is_active' => false])->assertNotFound();
    $this->put(route('admin.models.update', [$model->make, $model]), [
        'name' => 'Changed', 'is_active' => true, 'make_id' => $otherMake->id,
    ])->assertSessionHasErrors('make_id');
    $this->post(route('admin.models.store', $model->make), [
        'name' => 'New', 'is_active' => true, 'make_id' => $otherMake->id,
    ])->assertSessionHasErrors('make_id');

    expect($model->fresh()->make_id)->toBe($model->make_id);
    expect($model->fresh()->name)->toBe($model->name);
    $this->assertDatabaseCount('car_models', 1);
});

test('reference forms reject invalid names and activation values', function (array $payload, string $field) {
    $admin = User::factory()->create(['is_admin' => true]);
    $model = CarModel::factory()->create();
    $make = $model->make;

    $this->actingAs($admin)->post(route('admin.makes.store'), $payload)->assertSessionHasErrors($field);
    $this->put(route('admin.makes.update', $make), $payload)->assertSessionHasErrors($field);
    $this->post(route('admin.models.store', $make), $payload)->assertSessionHasErrors($field);
    $this->put(route('admin.models.update', [$make, $model]), $payload)->assertSessionHasErrors($field);

    $this->assertDatabaseCount('makes', 1);
    $this->assertDatabaseCount('car_models', 1);
    expect($make->fresh()->name)->toBe($make->name);
    expect($model->fresh()->name)->toBe($model->name);
})->with([
    'blank name' => [['name' => '   ', 'is_active' => true], 'name'],
    'non-string name' => [['name' => ['invalid'], 'is_active' => true], 'name'],
    'long name' => [['name' => str_repeat('a', 256), 'is_active' => true], 'name'],
    'missing active flag' => [['name' => 'Valid'], 'is_active'],
    'invalid active flag' => [['name' => 'Valid', 'is_active' => 'yes'], 'is_active'],
]);
