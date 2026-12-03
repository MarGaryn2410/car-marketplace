<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Filesystem;

class DeleteAccount
{
    public function __construct(private Filesystem $filesystem) {}

    public function handle(User $user): void
    {
        $user->listings()->eachById(function (Listing $listing): void {
            if ($listing->status === ListingStatus::Published) {
                $listing->status = ListingStatus::Withdrawn;
                if (! $listing->save()) {
                    throw new RuntimeException('Unable to withdraw an advert before cleanup.');
                }
            }
            $this->removeMedia($listing);
            if (! $listing->delete()) {
                throw new RuntimeException('Unable to delete an advert.');
            }
        });
        $this->removeMedia($user);

        DB::transaction(function () use ($user): void {
            $current = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($current->listings()->exists() || $current->media()->exists()) {
                throw new RuntimeException('Account content changed during deletion. Please retry.');
            }
            DB::table('password_reset_tokens')->where('email', $current->email)->delete();
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)->delete();
            }
            if (! $current->delete()) {
                throw new RuntimeException('Unable to delete the account.');
            }
        });
    }

    private function removeMedia(HasMedia $owner): void
    {
        foreach ($owner->media()->get() as $media) {
            $files = [];
            foreach (array_unique([$media->disk, $media->conversions_disk ?: $media->disk]) as $disk) {
                foreach (['', 'conversions', 'responsiveImages'] as $type) {
                    $directory = $this->filesystem->getMediaDirectory($media, $type);
                    foreach (Storage::disk($disk)->allFiles($directory) as $path) {
                        $files[$disk][$path] = $path;
                    }
                }
            }

            $this->filesystem->removeAllFiles($media);
            foreach ($files as $disk => $paths) {
                foreach ($paths as $path) {
                    if (Storage::disk($disk)->exists($path)) {
                        throw new RuntimeException('Media files remain after cleanup.');
                    }
                }
            }
            if (! $media->delete()) {
                throw new RuntimeException('Unable to delete a media record.');
            }
        }
    }
}
