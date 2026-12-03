<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('password can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/profile')
        ->put('/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile')
        ->assertSessionHas('success_message', 'Your password has been changed successfully.');

    $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    $this->get(route('profile.edit'))
        ->assertSee('Your password has been changed successfully.')
        ->assertSee('aria-label="Dismiss success notification"', false);
    $this->get(route('profile.edit'))->assertDontSee('Your password has been changed successfully.');
});

test('correct password must be provided to update password', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/profile')
        ->put('/password', [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasErrorsIn('updatePassword', 'current_password')
        ->assertRedirect('/profile')
        ->assertSessionMissing('success_message');
});
