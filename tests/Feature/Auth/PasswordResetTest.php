<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

test('reset password link screen can be rendered', function () {
    $response = $this->get('/forgot-password');

    $response->assertStatus(200);
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->from(route('password.request'))->post('/forgot-password', ['email' => $user->email])
        ->assertRedirect(route('password.request'))->assertSessionHas('status', __('passwords.sent'));

    Notification::assertSentTo($user, ResetPassword::class);
    $this->get(route('password.request'))->assertSee(__('passwords.sent'))
        ->assertSee('aria-label="Dismiss success notification"', false);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
        $response = $this->get('/reset-password/'.$notification->token);

        $response->assertStatus(200);

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $response = $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'))->assertSessionHas('status', __('passwords.reset'));
        expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
        $this->get(route('login'))->assertSee(__('passwords.reset'))
            ->assertSee('aria-label="Dismiss success notification"', false);

        return true;
    });
});

test('invalid reset tokens do not produce a success popup', function () {
    $user = User::factory()->create();

    $this->from(route('password.reset', ['token' => 'invalid']))->post(route('password.store'), [
        'email' => $user->email, 'token' => 'invalid',
        'password' => 'new-password', 'password_confirmation' => 'new-password',
    ])->assertSessionHasErrors('email')->assertSessionMissing('status')->assertSessionMissing('success_message');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});
