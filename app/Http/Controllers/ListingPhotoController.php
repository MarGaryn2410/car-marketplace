<?php

namespace App\Http\Controllers;

use App\Enums\ListingStatus;
use App\Http\Requests\StoreListingPhotoRequest;
use App\Models\Listing;
use App\Services\PerceptualPhotoHasher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ListingPhotoController extends Controller
{
    public function store(StoreListingPhotoRequest $request, Listing $listing, PerceptualPhotoHasher $hasher): RedirectResponse
    {
        $photos = [];
        foreach ($request->file('photos') as $photo) {
            $photos[] = $listing->addPhoto($photo);
        }
        $hasher->storeFor($photos);

        return redirect(route('listings.edit', $listing->slug).'#vehicle-photos')->with('status', 'Photos uploaded.');
    }

    public function destroy(Listing $listing, string $media): RedirectResponse
    {
        Gate::authorize('update', $listing);
        $photos = $listing->media()->where('collection_name', Listing::PHOTO_COLLECTION);
        $photo = (clone $photos)->findOrFail($media);

        if ($listing->status === ListingStatus::Published && $photos->count() <= 1) {
            throw ValidationException::withMessages(['photos' => 'Withdraw the advert before removing its last photo.']);
        }

        $photo->delete();

        return redirect(route('listings.edit', $listing->slug).'#vehicle-photos')->with('status', 'Photo removed.');
    }

    public function cover(Listing $listing, string $media): RedirectResponse
    {
        Gate::authorize('update', $listing);
        $photos = $listing->media()->where('collection_name', Listing::PHOTO_COLLECTION)->ordered()->get();
        $cover = $photos->find($media);
        abort_unless($cover, 404);
        $ids = array_values(array_filter($photos->modelKeys(), fn (int $id): bool => $id !== $cover->id));
        array_unshift($ids, $cover->id);
        Media::setNewOrder($ids);

        return redirect(route('listings.edit', $listing->slug).'#vehicle-photos')->with('status', 'Cover photo updated.');
    }
}
