<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('access-admin', fn (User $user): bool => $user->is_admin && $user->hasVerifiedEmail());
        View::composer('layouts.navigation', function (ViewInstance $view): void {
            $view->with('navigationFavoriteCount', auth()->user()?->favoriteListings()->count() ?? 0);
        });
    }
}
