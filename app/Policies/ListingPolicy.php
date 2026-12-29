<?php

namespace App\Policies;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;

class ListingPolicy
{
    public function view(?User $user, Listing $listing): bool
    {
        return $listing->status === ListingStatus::Published
            || ($user !== null && ($user->id === $listing->seller_id || $user->can('access-admin')));
    }

    public function sell(User $user): bool
    {
        return ! $user->is_admin;
    }

    public function create(User $user): bool
    {
        return $this->sell($user) && $user->hasVerifiedEmail();
    }

    public function favorite(User $user, Listing $listing): bool
    {
        return $listing->status === ListingStatus::Published;
    }

    public function update(User $user, Listing $listing): bool
    {
        return $this->create($user) && $user->id === $listing->seller_id;
    }

    public function delete(User $user, Listing $listing): bool
    {
        return $this->sell($user) && $user->id === $listing->seller_id;
    }

    public function publish(User $user, Listing $listing): bool
    {
        return $this->update($user, $listing)
            && in_array($listing->status, [ListingStatus::Draft, ListingStatus::Withdrawn], true);
    }

    public function withdraw(User $user, Listing $listing): bool
    {
        return $this->update($user, $listing) && $listing->status === ListingStatus::Published;
    }

    public function markAsSold(User $user, Listing $listing): bool
    {
        return $this->update($user, $listing) && $listing->status === ListingStatus::Published;
    }

    public function hide(User $user, Listing $listing): bool
    {
        return $user->is_admin && $user->hasVerifiedEmail() && $listing->status === ListingStatus::Published;
    }

    public function unhide(User $user, Listing $listing): bool
    {
        return $user->is_admin && $user->hasVerifiedEmail() && $listing->status === ListingStatus::Hidden;
    }
}
