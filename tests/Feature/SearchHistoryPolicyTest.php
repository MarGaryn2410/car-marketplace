<?php

use App\Models\SearchHistory;
use App\Models\User;
use App\Policies\SearchHistoryPolicy;
use Illuminate\Support\Facades\Gate;

test('Laravel discovers the search history policy', function () {
    expect(Gate::getPolicyFor(SearchHistory::class))->toBeInstanceOf(SearchHistoryPolicy::class);
});

test('search history access is private to the owner without an administrator bypass', function (string $role, bool $ownsHistory) {
    $history = SearchHistory::factory()->create();
    $user = match ($role) {
        'owner' => $history->user,
        'unverified owner' => tap($history->user, fn (User $owner) => $owner->forceFill(['email_verified_at' => null])->save()),
        'other user' => User::factory()->create(),
        'administrator' => User::factory()->create(['is_admin' => true]),
        default => null,
    };

    expect(Gate::forUser($user)->allows('view', $history))->toBe($ownsHistory);
    expect(Gate::forUser($user)->allows('delete', $history))->toBe($ownsHistory);
    expect(Gate::forUser($user)->allows('viewAny', SearchHistory::class))->toBe($user !== null);
    expect(Gate::forUser($user)->allows('deleteAny', SearchHistory::class))->toBe($user !== null);
})->with([
    ['owner', true], ['unverified owner', true], ['other user', false], ['administrator', false], ['guest', false],
]);
