<?php

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

test('email verification screen can be rendered', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get('/verify-email');

    $response->assertStatus(200);
});

test('email can be verified', function () {
    $user = User::factory()->unverified()->create();

    Event::fake();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)]
    );

    $response = $this->actingAs($user)->get($verificationUrl);

    Event::assertDispatched(Verified::class);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $response->assertRedirect(route('dashboard', absolute: false).'?verified=1')
        ->assertSessionHas('success_message', 'Your email address has been verified successfully.');
    $this->followingRedirects()->get($response->headers->get('Location'))
        ->assertSee('Your email address has been verified successfully.')
        ->assertSee('aria-label="Dismiss success notification"', false);
    $this->get(route('listings.index'))->assertDontSee('Your email address has been verified successfully.');
});

test('email is not verified with invalid hash', function () {
    $user = User::factory()->unverified()->create();

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1('wrong-email')]
    );

    $this->actingAs($user)->get($verificationUrl)->assertForbidden()->assertSessionMissing('success_message');

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('resending verification displays one popup on the verification screen', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->from(route('verification.notice'))->post(route('verification.send'))
        ->assertRedirect(route('verification.notice'))->assertSessionHas('status', 'verification-link-sent');

    Notification::assertSentTo($user, VerifyEmail::class);
    $response = $this->get(route('verification.notice'))->assertSee('A new verification link has been sent to your email address.');
    expect(substr_count($response->getContent(), 'aria-label="Dismiss success notification"'))->toBe(1);
});

test('an already verified email link displays an accurate confirmation', function () {
    $user = User::factory()->create();
    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]);

    $this->actingAs($user)->get($url)->assertSessionHas('success_message', 'Your email address is already verified.');
});
