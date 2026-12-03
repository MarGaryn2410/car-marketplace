<?php

use App\Models\User;

test('new users are not administrators by default', function () {
    $user = User::factory()->create();

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'is_admin' => false,
    ]);
});

test('users cannot make themselves administrators through the profile form', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch('/profile', [
        'name' => $user->name,
        'username' => $user->username,
        'email' => $user->email,
        'is_admin' => true,
    ]);

    expect($user->fresh()->is_admin)->toBeFalse();
});
