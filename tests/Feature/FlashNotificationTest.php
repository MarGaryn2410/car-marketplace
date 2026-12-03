<?php

use App\Models\Make;
use App\Models\User;

test('both layouts display one readable popup for existing success statuses', function (string $status, string $message, string $routeName) {
    $response = $this->withSession(['status' => $status])->get(route($routeName))
        ->assertSee($message);

    expect(substr_count($response->getContent(), 'aria-label="Dismiss success notification"'))->toBe(1);
})->with([
    ['profile-updated', 'Your profile has been updated.'],
    ['password-updated', 'Your password has been changed successfully.'],
    ['verification-link-sent', 'A new verification link has been sent to your email address.'],
    ['deletion-email-sent', 'Your account has not been deleted.'],
    ['Listing saved.', 'Listing saved.'],
])->with(['dashboard', 'login']);

test('an explicit success message takes priority without duplicate popups', function () {
    $response = $this->withSession([
        'status' => 'password-updated', 'success_message' => 'Explicit success feedback.',
    ])->get(route('dashboard'))->assertSee('Explicit success feedback.')
        ->assertDontSee('Your password has been changed successfully.');

    expect(substr_count($response->getContent(), 'aria-label="Dismiss success notification"'))->toBe(1);
});

test('popup messages are escaped instead of rendered as markup', function () {
    $message = '<script>alert("message")</script>';

    $this->withSession(['success_message' => $message])->get(route('dashboard'))
        ->assertSee($message)->assertDontSee($message, false);
});

test('visiting a verification query parameter cannot invent a success popup', function () {
    $this->followingRedirects()->get(route('dashboard', ['verified' => 1]))
        ->assertDontSee('aria-label="Dismiss success notification"', false);
});

test('success feedback survives an intended filtered homepage redirect and then expires', function () {
    $make = Make::factory()->create();
    $user = User::factory()->create();
    $this->withSession(['url.intended' => route('dashboard', ['make_id' => $make->id])]);

    $this->followingRedirects()->post(route('login'), ['email' => $user->email, 'password' => 'password'])
        ->assertSee('You have been signed in successfully.')
        ->assertViewIs('listings.browse');

    $this->get(route('listings.index', ['make_id' => $make->id]))
        ->assertDontSee('You have been signed in successfully.');
});
