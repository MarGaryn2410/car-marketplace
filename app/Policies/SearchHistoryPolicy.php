<?php

namespace App\Policies;

use App\Models\SearchHistory;
use App\Models\User;

class SearchHistoryPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, SearchHistory $searchHistory): bool
    {
        return $user->id === $searchHistory->user_id;
    }

    public function delete(User $user, SearchHistory $searchHistory): bool
    {
        return $this->view($user, $searchHistory);
    }

    public function deleteAny(User $user): bool
    {
        return true;
    }
}
