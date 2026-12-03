<?php

use App\Models\Listing;
use App\Models\User;
use App\Notifications\ConfirmAccountDeletion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get('/profile');

    $response->assertOk();
});

test('owners can request deletion email without removing their adverts yet', function () {
    Notification::fake();
    $listing = Listing::factory()->create();
    $seller = $listing->seller;

    $this->actingAs($seller)->from(route('profile.edit'))->delete(route('profile.destroy'), [
        'password' => 'password',
    ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));

    $this->assertAuthenticatedAs($seller);
    $this->assertModelExists($seller);
    $this->assertModelExists($listing);
    Notification::assertSentTo($seller, ConfirmAccountDeletion::class);
    $this->get(route('profile.edit'))->assertSee('Your account has not been deleted.')
        ->assertSee('aria-label="Dismiss success notification"', false);
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'username' => $user->username,
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $user->refresh();

    $this->assertSame('Test User', $user->name);
    $this->assertSame('test@example.com', $user->email);
    $this->assertNull($user->email_verified_at);
    $this->get(route('profile.edit'))->assertSee('Your profile has been updated.')
        ->assertSee('aria-label="Dismiss success notification"', false);
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'username' => $user->username,
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $this->assertNotNull($user->refresh()->email_verified_at);
});

test('account deletion requests send email without immediately deleting the account', function () {
    Notification::fake();
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete('/profile', [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $this->assertAuthenticatedAs($user);
    $this->assertModelExists($user);
    Notification::assertSentTo($user, ConfirmAccountDeletion::class);
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/profile')
        ->delete('/profile', [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrorsIn('userDeletion', 'password')
        ->assertRedirect('/profile');

    $this->assertNotNull($user->fresh());
});

test('profile avatars are stored through media library without overwriting the legacy image field', function () {
    Storage::fake('public');
    config(['media-library.image_driver' => 'gd', 'media-library.image_optimizers' => []]);
    $user = User::factory()->create(['image' => null]);

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Updated seller', 'username' => $user->username, 'email' => $user->email,
        'image' => UploadedFile::fake()->image('avatar.jpg'),
    ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));

    expect($user->fresh()->name)->toBe('Updated seller');
    expect($user->fresh()->image)->toBeNull();
    $avatar = $user->fresh()->getFirstMedia('avatar');
    expect($avatar)->not->toBeNull();
    Storage::disk('public')->assertExists($avatar->getPathRelativeToRoot());
});

test('profile updates reject SVG avatars without changing the user', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $svg = UploadedFile::fake()->createWithContent('avatar.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" /></svg>');

    $this->actingAs($user)->from(route('profile.edit'))->patch(route('profile.update'), [
        'name' => 'Changed', 'username' => $user->username, 'email' => $user->email, 'image' => $svg,
    ])->assertSessionHasErrors('image')->assertRedirect(route('profile.edit'));

    expect($user->fresh()->name)->toBe($user->name);
    expect($user->fresh()->media()->count())->toBe(0);
});
