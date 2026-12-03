<?php

use App\Models\User;
use Database\Seeders\DemoSellerSeeder;
use Illuminate\Support\Facades\Hash;

test('the local demo seeder creates one clearly labelled seller without adverts or administrator access', function () {
    $this->app->instance('env', 'local');

    $this->seed(DemoSellerSeeder::class);
    $original = User::where('email', 'demo-seller@example.com')->sole();
    $password = $original->getAuthPassword();
    $this->seed(DemoSellerSeeder::class);

    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('listings', 0);
    $user = $original->fresh();
    expect($user->name)->toBe('Demo Seller (DEMO DATA)');
    expect($user->bio)->toContain('DEMO DATA');
    expect($user->is_admin)->toBeFalse();
    expect($user->hasVerifiedEmail())->toBeFalse();
    expect($user->getAuthPassword())->toBe($password);
    expect(Hash::check('demo-password', $user->getAuthPassword()))->toBeTrue();
});

test('demo seeding preserves an existing accounts details and password', function () {
    $this->app->instance('env', 'local');
    $user = User::factory()->create([
        'email' => 'demo-seller@example.com', 'name' => 'Existing seller', 'password' => 'changed-password',
    ]);
    $attributes = $user->fresh()->getAttributes();

    $this->seed(DemoSellerSeeder::class);
    $this->seed(DemoSellerSeeder::class);

    expect($user->fresh()->getAttributes())->toBe($attributes);
    $this->assertDatabaseCount('users', 1);
});

test('demo seeding refuses every non-local environment', function (string $environment) {
    $this->app->instance('env', $environment);

    expect(fn () => (new DemoSellerSeeder)->run())
        ->toThrow(LogicException::class, 'DemoSellerSeeder may only run in the local environment.');

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('listings', 0);
})->with(['production', 'staging', 'testing']);
