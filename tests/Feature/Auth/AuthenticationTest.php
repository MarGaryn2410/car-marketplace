<?php

use App\Models\User;

test('login screen can be rendered', function () {
    $response = $this->get('/login');

    $response->assertStatus(200);
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false))
        ->assertSessionHas('success_message', 'You have been signed in successfully.');
    $this->get(route('dashboard'))->assertSee('You have been signed in successfully.');
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $response = $this->followingRedirects()->from(route('login'))->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertOk()->assertSee(__('auth.failed'))->assertSessionMissing('success_message');

    $this->assertGuest();
    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $alerts = (new DOMXPath($document))->query('//ul[@role="alert"]');

    expect($alerts->length)->toBe(1);
    expect(trim($alerts->item(0)->textContent))->toBe(__('auth.failed'));
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/logout');

    $this->assertGuest();
    $response->assertRedirect('/')->assertSessionHas('success_message', 'You have been signed out.');
    $this->get(route('dashboard'))->assertSee('You have been signed out.');
});
