<?php

use App\Http\Controllers\AccountDeletionController;
use App\Http\Controllers\AdminCarModelController;
use App\Http\Controllers\AdminDuplicatePhotoController;
use App\Http\Controllers\AdminListingController;
use App\Http\Controllers\AdminMakeController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\ListingController;
use App\Http\Controllers\ListingPhotoController;
use App\Http\Controllers\ListingPublicationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicListingController;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\SearchHistoryController;
use App\Http\Controllers\SoldListingController;
use Illuminate\Support\Facades\Route;

Route::get('/@{user:username}', [PublicProfileController::class, 'show'])
    ->name('profile.show');

Route::get('/', [PublicListingController::class, 'index'])
    ->name('dashboard');

Route::get('/listings', [PublicListingController::class, 'index'])->name('listings.index');

Route::middleware(['auth', 'verified', 'can:access-admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/duplicate-photos', [AdminDuplicatePhotoController::class, 'index'])->name('duplicates.index');
    Route::get('/duplicate-photos/{sha256}', [AdminDuplicatePhotoController::class, 'show'])->where('sha256', '[a-f0-9]{64}')->name('duplicates.show');
    Route::resource('makes', AdminMakeController::class)->only(['index', 'store', 'edit', 'update']);
    Route::get('/makes/{make}/models/create', [AdminCarModelController::class, 'create'])->name('models.create');
    Route::post('/makes/{make}/models', [AdminCarModelController::class, 'store'])->name('models.store');
    Route::get('/makes/{make}/models/{carModel}/edit', [AdminCarModelController::class, 'edit'])->scopeBindings()->name('models.edit');
    Route::put('/makes/{make}/models/{carModel}', [AdminCarModelController::class, 'update'])->scopeBindings()->name('models.update');
    Route::get('/listings', [AdminListingController::class, 'index'])->name('listings.index');
    Route::post('/listings/{listing:slug}/hide', [AdminListingController::class, 'hide'])->name('listings.hide');
    Route::delete('/listings/{listing:slug}/hide', [AdminListingController::class, 'unhide'])->name('listings.unhide');
});

Route::middleware('auth', 'verified')->group(function () {
    Route::get('/my-listings', [ListingController::class, 'index'])->name('listings.mine');
    Route::resource('listings', ListingController::class)->only(['create', 'store', 'edit', 'update'])
        ->scoped(['listing' => 'slug']);
    Route::post('/listings/{listing:slug}/photos', [ListingPhotoController::class, 'store'])->name('listings.photos.store');
    Route::delete('/listings/{listing:slug}/photos/{media}', [ListingPhotoController::class, 'destroy'])->name('listings.photos.destroy');
    Route::put('/listings/{listing:slug}/photos/{media}/cover', [ListingPhotoController::class, 'cover'])->name('listings.photos.cover');
    Route::post('/listings/{listing:slug}/publication', [ListingPublicationController::class, 'store'])->name('listings.publish');
    Route::delete('/listings/{listing:slug}/publication', [ListingPublicationController::class, 'destroy'])->name('listings.withdraw');
    Route::post('/listings/{listing:slug}/sold', [SoldListingController::class, 'store'])->name('listings.sold');
});

Route::middleware('auth')->group(function () {
    Route::get('/my-searches', [SearchHistoryController::class, 'index'])->name('search-histories.index');
    Route::get('/my-searches/clear', [SearchHistoryController::class, 'confirmClear'])->name('search-histories.confirm-clear');
    Route::delete('/my-searches', [SearchHistoryController::class, 'clear'])->name('search-histories.clear');
    Route::get('/my-searches/{searchHistory}/search', [SearchHistoryController::class, 'rerun'])->name('search-histories.rerun');
    Route::delete('/my-searches/{searchHistory}', [SearchHistoryController::class, 'destroy'])->name('search-histories.destroy');
    Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');
    Route::post('/listings/{listing:slug}/favorite', [FavoriteController::class, 'store'])->name('favorites.store');
    Route::delete('/listings/{listing:slug}/favorite', [FavoriteController::class, 'destroy'])->name('favorites.destroy');
    Route::delete('/listings/{listing:slug}', [ListingController::class, 'destroy'])->name('listings.destroy');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->middleware('throttle:3,10')->name('profile.destroy');
    Route::get('/profile/deletion/{user}', [AccountDeletionController::class, 'show'])->middleware('signed')->name('profile.deletion.confirm');
    Route::delete('/profile/deletion/{user}', [AccountDeletionController::class, 'destroy'])->middleware(['signed', 'throttle:5,10'])->name('profile.deletion.destroy');
});

require __DIR__.'/auth.php';

Route::get('/listings/{listing:slug}', [PublicListingController::class, 'show'])->name('listings.show');
