<?php

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\SearchHistory;
use App\Models\User;
use App\Notifications\ConfirmAccountDeletion;
use App\Services\DeleteAccount;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\MediaLibrary\MediaCollections\Filesystem;

function accountDeletionTestUrl(User $user): string
{
    return URL::temporarySignedRoute('profile.deletion.confirm', now()->addMinutes(30), [
        'user' => $user->id,
        'fingerprint' => hash('sha256', $user->email.'|'.$user->getAuthPassword()),
    ]);
}

test('emailed signed links show confirmation and only the final action deletes the account', function () {
    Notification::fake();
    $user = User::factory()->create();
    $url = null;

    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('profile.edit'));
    Notification::assertSentTo($user, ConfirmAccountDeletion::class, function ($notification) use (&$url): bool {
        $url = $notification->url;

        return str_contains($url, 'signature=');
    });
    $this->get($url)->assertOk()->assertSee('Confirm permanent deletion');
    $this->assertModelExists($user);
    $this->delete($url, ['password' => 'password'])->assertRedirect('/')
        ->assertSessionHas('success_message', 'Your account has been permanently deleted.');

    $this->assertModelMissing($user);
    $this->assertGuest();
    $this->get(route('dashboard'))
        ->assertSee('Your account has been permanently deleted.')
        ->assertSee('aria-label="Dismiss success notification"', false);
    $this->get(route('dashboard'))->assertDontSee('Your account has been permanently deleted.');
});

test('deletion links reject guests other accounts tampering and expiration', function () {
    $user = User::factory()->create();
    $url = accountDeletionTestUrl($user);

    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    $this->delete($url, ['password' => 'password'])->assertForbidden();
    $this->actingAs($user)->get($url.'&extra=changed')->assertForbidden();
    $this->delete(route('profile.deletion.destroy', $user), ['password' => 'password'])->assertForbidden();
    $this->travel(31)->minutes();
    $this->get($url)->assertForbidden();
    $this->delete($url, ['password' => 'password'])->assertForbidden();
    $this->travelBack();

    $this->assertModelExists($user);
});

test('signed account deletion removes search history only after password confirmation and preserves other users history', function () {
    Notification::fake();
    $user = User::factory()->create();
    $histories = SearchHistory::factory()->for($user)->count(2)->create();
    $otherHistory = SearchHistory::factory()->create();
    $url = null;

    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect(route('profile.edit'));
    Notification::assertSentTo($user, ConfirmAccountDeletion::class, function ($notification) use (&$url): bool {
        $url = $notification->url;

        return str_contains($url, 'signature=');
    });
    $this->get($url)->assertOk();
    $this->from($url)->delete($url, ['password' => 'wrong'])
        ->assertSessionHasErrorsIn('userDeletion', 'password');
    $this->assertAuthenticatedAs($user);
    $this->assertModelExists($user);
    foreach ($histories as $history) {
        $this->assertModelExists($history);
    }

    $this->delete($url, ['password' => 'password'])->assertRedirect('/');

    $this->assertGuest();
    $this->assertModelMissing($user);
    $this->assertDatabaseMissing('search_histories', ['user_id' => $user->id]);
    $this->assertModelExists($otherHistory);
    $this->assertModelExists($otherHistory->user);
});

test('changing email or password invalidates deletion links', function (string $attribute, string $value) {
    $user = User::factory()->create();
    $url = accountDeletionTestUrl($user);
    $user->forceFill([$attribute => $value])->save();

    $this->actingAs($user)->get($url)->assertForbidden();
    $this->delete($url, ['password' => 'password'])->assertForbidden();

    $this->assertModelExists($user);
})->with([
    ['email', 'changed@example.com'],
    ['password', 'changed-password'],
]);

test('final deletion rechecks password and cleans adverts created after requesting a link', function () {
    $user = User::factory()->create();
    $url = accountDeletionTestUrl($user);

    $this->actingAs($user)->from($url)->delete($url, ['password' => 'wrong'])->assertSessionHasErrorsIn('userDeletion', 'password');
    $this->assertModelExists($user);
    $listing = Listing::factory()->for($user, 'seller')->create();
    $this->delete($url, ['password' => 'password'])->assertRedirect('/');

    $this->assertGuest();
    $this->assertModelMissing($user);
    $this->assertModelMissing($listing);
});

test('account deletion removes owned media history favourites and reset tokens while preserving other sellers', function () {
    Storage::fake('public');
    config(['media-library.image_driver' => 'gd', 'media-library.image_optimizers' => []]);
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);
    $user = $listing->seller;
    $url = accountDeletionTestUrl($user);
    $photo = $listing->addPhoto(UploadedFile::fake()->image('car.jpg'));
    $originalPath = $photo->getPathRelativeToRoot();
    $previewPath = $photo->getPathRelativeToRoot('preview');
    $avatar = $user->addMedia(UploadedFile::fake()->image('avatar.jpg'))->toMediaCollection('avatar', 'public');
    $avatarPath = $avatar->getPathRelativeToRoot();
    $listing->priceChanges()->create(['price_cents' => $listing->price_cents, 'recorded_at' => now()]);
    $other = Listing::factory()->create();
    $otherPhoto = $other->addPhoto(UploadedFile::fake()->image('other.jpg'));
    $otherPath = $otherPhoto->getPathRelativeToRoot();
    $user->favoriteListings()->attach($other);
    $other->seller->favoriteListings()->attach($listing);
    DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'old-token', 'created_at' => now()]);

    $this->actingAs($user)->delete($url, ['password' => 'password'])->assertRedirect('/');

    $this->assertGuest();
    $this->assertModelMissing($user);
    $this->assertModelMissing($listing);
    $this->assertModelMissing($photo);
    $this->assertModelMissing($avatar);
    Storage::disk('public')->assertMissing([$originalPath, $previewPath, $avatarPath]);
    $this->assertDatabaseCount('favorites', 0);
    $this->assertDatabaseCount('listing_price_changes', 0);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    $this->assertModelExists($other);
    $this->assertModelExists($other->seller);
    Storage::disk('public')->assertExists($otherPath);
});

test('failed file removal keeps the account and media record available for retry', function () {
    Storage::fake('public');
    config(['media-library.image_driver' => 'gd', 'media-library.image_optimizers' => []]);
    $listing = Listing::factory()->create(['status' => ListingStatus::Published]);
    $user = $listing->seller;
    $url = accountDeletionTestUrl($user);
    $photo = $listing->addPhoto(UploadedFile::fake()->image('car.jpg'));
    $path = $photo->getPathRelativeToRoot();
    $history = SearchHistory::factory()->for($user)->create();
    $this->partialMock(Filesystem::class)->shouldReceive('removeAllFiles')->once()->andReturnNull();

    $this->actingAs($user)->from($url)->delete($url, ['password' => 'password'])
        ->assertSessionHasErrorsIn('userDeletion', 'password')
        ->assertSessionMissing('success_message');

    $this->assertAuthenticatedAs($user);
    $this->assertModelExists($user);
    $this->assertModelExists($listing);
    $this->assertModelExists($photo);
    $this->assertModelExists($history);
    Storage::disk('public')->assertExists($path);
    expect($listing->fresh()->status)->toBe(ListingStatus::Withdrawn);

    app()->forgetInstance(Filesystem::class);
    $this->delete($url, ['password' => 'password'])->assertRedirect('/');

    $this->assertModelMissing($user);
    $this->assertModelMissing($listing);
    $this->assertModelMissing($history);
    Storage::disk('public')->assertMissing($path);
});

test('account cleanup removes only the deleted users database sessions', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    $other = User::factory()->create();
    DB::table('sessions')->insert([
        ['id' => 'deleted-user-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'other-user-session', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
    ]);

    app(DeleteAccount::class)->handle($user);

    $this->assertDatabaseMissing('sessions', ['id' => 'deleted-user-session']);
    $this->assertDatabaseHas('sessions', ['id' => 'other-user-session']);
    $this->assertModelExists($other);
});
