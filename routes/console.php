<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\DefaultPathGenerator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('marketplace:make-admin {email : Email address of an existing verified account}', function (): int {
    $user = User::where('email', $this->argument('email'))->first();

    if ($user === null || ! $user->hasVerifiedEmail()) {
        $this->error('An existing account with a verified email address is required.');

        return 1;
    }

    $user->is_admin = true;
    $user->save();
    $this->info('Administrator access granted.');

    return 0;
})->purpose('Deliberately grant administrator access to an existing verified account');

Artisan::command('blog:purge-media', function (): int {
    if (config('media-library.path_generator') !== DefaultPathGenerator::class
        || config('media-library.prefix', '') !== ''
        || config('media-library.custom_path_generators', []) !== []) {
        $this->error('Legacy cleanup requires the default unprefixed media paths. Review custom storage paths before proceeding.');

        return 1;
    }

    try {
        Media::where('model_type', 'App\\Models\\Post')->eachById(function (Media $media): void {
            $directory = (string) $media->id;
            foreach (array_unique([$media->disk, $media->conversions_disk ?: $media->disk]) as $disk) {
                $storage = Storage::disk($disk);
                if ($storage->directoryExists($directory)) {
                    if (! $storage->deleteDirectory($directory) || $storage->directoryExists($directory)) {
                        throw new RuntimeException('Unable to remove legacy media directory '.$directory.'.');
                    }
                }
            }
            // The retired Post model is unavailable; files were explicitly removed and verified above.
            DB::table('media')->where('id', $media->id)->delete();
        });
    } catch (Throwable $exception) {
        report($exception);
        $this->error('Legacy media cleanup stopped. Completed removals are permanent; fix storage access and retry.');

        return 1;
    }

    $this->info('Legacy post media removed. Marketplace photos and avatars were retained.');

    return 0;
})->purpose('Permanently remove legacy post media files and records before retiring blog tables');
