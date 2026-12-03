<?php

use App\Models\Listing;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

function legacyMediaTestRow(): int
{
    return DB::table('media')->insertGetId([
        'model_type' => 'App\\Models\\Post', 'model_id' => 42, 'collection_name' => 'post-image',
        'name' => 'Old photo', 'file_name' => 'old.jpg', 'disk' => 'public', 'size' => 4,
        'manipulations' => '[]', 'custom_properties' => '[]', 'generated_conversions' => '[]', 'responsive_images' => '[]',
    ]);
}

test('retired blog tables are absent and marketplace tables remain', function () {
    $listing = Listing::factory()->create();
    $migration = require database_path('migrations/2026_11_16_120000_drop_legacy_blog_tables.php');

    $migration->up();

    foreach (['posts', 'categories', 'followers', 'claps'] as $table) {
        expect(Schema::hasTable($table))->toBeFalse();
    }
    $this->assertModelExists($listing);
    expect(Schema::hasTable('media'))->toBeTrue();
});

test('retired blog endpoints return not found', function (string $method, string $url) {
    $this->actingAs(User::factory()->create())->{$method}($url)->assertNotFound();
})->with([
    ['get', '/blog'], ['get', '/my-posts'], ['get', '/post/create'], ['post', '/post/create'],
    ['get', '/post/example'], ['put', '/post/1'], ['delete', '/post/1'],
    ['get', '/category/1'], ['get', '/@someone/old-post'], ['post', '/follow/someone'], ['post', '/clap/1'],
]);

test('legacy media cleanup is repeatable and preserves marketplace files', function () {
    Storage::fake('public');
    $id = legacyMediaTestRow();
    Storage::disk('public')->put($id.'/old.jpg', 'old');
    Storage::disk('public')->put($id.'/conversions/preview.jpg', 'preview');
    Storage::disk('public')->put('marketplace-kept/photo.jpg', 'keep');

    $this->artisan('blog:purge-media')->assertSuccessful();
    $this->artisan('blog:purge-media')->assertSuccessful();

    $this->assertDatabaseMissing('media', ['id' => $id]);
    Storage::disk('public')->assertMissing([$id.'/old.jpg', $id.'/conversions/preview.jpg']);
    Storage::disk('public')->assertExists('marketplace-kept/photo.jpg');
});

test('blog table retirement refuses to orphan legacy media', function () {
    $id = legacyMediaTestRow();
    $migration = require database_path('migrations/2026_11_16_120000_drop_legacy_blog_tables.php');

    expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'Run php artisan blog:purge-media');

    $this->assertDatabaseHas('media', ['id' => $id]);
});

test('failed legacy file removal retains the media record for retry', function () {
    $id = legacyMediaTestRow();
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('directoryExists')->with((string) $id)->once()->andReturnTrue();
    $disk->shouldReceive('deleteDirectory')->with((string) $id)->once()->andReturnFalse();
    Storage::shouldReceive('disk')->with('public')->once()->andReturn($disk);

    $this->artisan('blog:purge-media')->assertFailed();

    $this->assertDatabaseHas('media', ['id' => $id]);
});

test('legacy cleanup refuses unsupported storage paths', function () {
    $id = legacyMediaTestRow();
    config(['media-library.prefix' => 'custom']);

    $this->artisan('blog:purge-media')->assertFailed();

    $this->assertDatabaseHas('media', ['id' => $id]);
});
