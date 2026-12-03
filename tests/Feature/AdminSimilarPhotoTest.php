<?php

use App\Enums\ListingStatus;
use App\Models\CarModel;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function () {
    Storage::fake('public');
    config([
        'media-library.image_driver' => 'gd', 'media-library.image_optimizers' => [],
        'marketplace.image_analysis.phash_threshold' => 8,
    ]);
});

function similarReviewPhoto(Listing $listing, ?string $hash): Media
{
    $photo = $listing->addPhoto(UploadedFile::fake()->image('review.jpg'));
    $photo->phash = $hash;
    $photo->save();

    return $photo;
}

test('similarity review includes private adverts and same sellers but never changes adverts or photos', function () {
    $first = Listing::factory()->create(['status' => ListingStatus::Hidden]);
    $second = Listing::factory()->for($first->carModel)->for($first->seller, 'seller')->create(['status' => ListingStatus::Draft]);
    $firstPhoto = similarReviewPhoto($first, '0000000000000000');
    $secondPhoto = similarReviewPhoto($second, '00000000000000ff');
    $firstPhoto->sha256 = null;
    $firstPhoto->save();
    $path = $firstPhoto->getPathRelativeToRoot();
    $before = Storage::disk('public')->get($path);
    Process::fake();

    $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('admin.duplicates.index'))->assertOk()
        ->assertSee('Visually similar photos')->assertSee('Possible duplicate, for review')->assertSee('not proof of fraud')
        ->assertSee(route('listings.show', $first->slug))->assertSee(route('listings.show', $second->slug))
        ->assertSee($firstPhoto->getUrl('preview'))
        ->assertViewHas('similarPairs', fn ($pairs): bool => $pairs->total() === 1
            && $pairs->first()['first']->id === $firstPhoto->id && $pairs->first()['second']->id === $secondPhoto->id
            && $pairs->first()['distance'] === 8);

    expect($first->fresh()->status)->toBe(ListingStatus::Hidden);
    expect($second->fresh()->status)->toBe(ListingStatus::Draft);
    expect($firstPhoto->fresh()->phash)->toBe('0000000000000000');
    expect(Storage::disk('public')->get($path))->toBe($before);
    Process::assertNothingRan();
});

test('only different adverts with both matching make and model are compared', function () {
    $first = Listing::factory()->create();
    $sameAdvertPhoto = similarReviewPhoto($first, '0000000000000000');
    similarReviewPhoto($first, '0000000000000000');
    $otherModel = CarModel::factory()->for($first->make)->create();
    $differentModel = Listing::factory()->for($otherModel)->create();
    $differentMake = Listing::factory()->create();
    similarReviewPhoto($differentModel, '0000000000000000');
    similarReviewPhoto($differentMake, '0000000000000000');

    $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('admin.duplicates.index'))->assertOk()
        ->assertViewHas('similarPairs', fn ($pairs): bool => $pairs->total() === 0)
        ->assertViewHas('photoComparisonCount', 0);

    $this->assertModelExists($sameAdvertPhoto);
});

test('missing hashes are counted across listing statuses while malformed hashes and avatars do not match', function () {
    $first = Listing::factory()->create();
    $second = Listing::factory()->for($first->carModel)->create(['status' => ListingStatus::Sold]);
    similarReviewPhoto($first, null);
    similarReviewPhoto($second, '');
    similarReviewPhoto($first, '0000000000000000');
    similarReviewPhoto($second, 'invalid-hash');
    $admin = User::factory()->create(['is_admin' => true]);
    $admin->addMedia(UploadedFile::fake()->image('avatar.jpg'))->withProperties(['phash' => null])->toMediaCollection('avatar', 'public');

    $this->actingAs($admin)->get(route('admin.duplicates.index'))->assertOk()
        ->assertViewHas('photosWithoutPhash', 2)
        ->assertViewHas('similarPairs', fn ($pairs): bool => $pairs->total() === 0)
        ->assertViewHas('photoComparisonCount', 0);
});

test('review threshold is configured server side and includes its exact boundary', function (mixed $threshold, ?int $accepted, int $matches) {
    config(['marketplace.image_analysis.phash_threshold' => $threshold]);
    $first = Listing::factory()->create();
    $second = Listing::factory()->for($first->carModel)->create();
    similarReviewPhoto($first, '0000000000000000');
    similarReviewPhoto($second, '00000000000000ff');

    $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('admin.duplicates.index', ['threshold' => 64]))->assertOk()
        ->assertViewHas('similarityThreshold', $accepted)
        ->assertViewHas('similarPairs', fn ($pairs): bool => $pairs->total() === $matches);
})->with([
    'not configured' => [null, null, 0],
    'zero is configured' => [0, 0, 0],
    'below boundary' => [7, 7, 0],
    'exact boundary' => [8, 8, 1],
    'dotenv string' => ['8', 8, 1],
    'negative' => [-1, null, 0],
    'beyond 64 bits' => [65, null, 0],
    'invalid' => ['not an integer', null, 0],
]);

test('zero threshold still suggests equal hashes from different adverts', function () {
    config(['marketplace.image_analysis.phash_threshold' => 0]);
    $first = Listing::factory()->create();
    $second = Listing::factory()->for($first->carModel)->create();
    similarReviewPhoto($first, '0000000000000000');
    similarReviewPhoto($second, '0000000000000000');

    $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('admin.duplicates.index'))
        ->assertViewHas('similarPairs', fn ($pairs): bool => $pairs->total() === 1 && $pairs->first()['distance'] === 0);
});

test('missing previews show a placeholder and never link to the original file', function () {
    $first = Listing::factory()->create();
    $second = Listing::factory()->for($first->carModel)->create();
    $photo = similarReviewPhoto($first, '0000000000000000');
    similarReviewPhoto($second, '0000000000000000');
    $photo->generated_conversions = [];
    $photo->sha256 = null;
    $photo->save();

    $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('admin.duplicates.index'))
        ->assertSee('Photo preview unavailable')->assertDontSee($photo->getUrl(), false);
});

test('similarity suggestions stay off seller pages and escape reference names in the admin view', function () {
    $model = CarModel::factory()->create(['name' => '<script>model()</script>']);
    $first = Listing::factory()->for($model)->create(['status' => ListingStatus::Published]);
    $second = Listing::factory()->for($model)->create(['status' => ListingStatus::Draft]);
    similarReviewPhoto($first, '0000000000000000');
    similarReviewPhoto($second, '0000000000000000');

    $this->get(route('listings.show', $first->slug))->assertOk()
        ->assertDontSee('Visually similar photos')->assertDontSee('Possible duplicate, for review');
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('admin.duplicates.index'))
        ->assertSee($model->name)->assertDontSee($model->name, false);
});

test('similar pairs paginate separately from exact groups without repeated or reversed pairs', function () {
    $first = Listing::factory()->create();
    $second = Listing::factory()->for($first->carModel)->create();
    for ($index = 0; $index < 5; $index++) {
        similarReviewPhoto($first, '0000000000000000');
        similarReviewPhoto($second, '0000000000000000');
    }
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $keys = [];

    foreach ([1 => 20, 2 => 5] as $page => $count) {
        $response = $this->get(route('admin.duplicates.index', ['page' => 2, 'similar_page' => $page]))->assertOk();
        $pairs = $response->viewData('similarPairs');
        expect($pairs->total())->toBe(25);
        expect($pairs->count())->toBe($count);
        foreach ($pairs as $pair) {
            expect($pair['first']->id)->toBeLessThan($pair['second']->id);
            $keys[] = $pair['first']->id.':'.$pair['second']->id;
        }
        parse_str(parse_url($pairs->url($page === 1 ? 2 : 1), PHP_URL_QUERY), $query);
        expect($query['page'])->toBe('2');
        expect($query['similar_page'])->toBe((string) ($page === 1 ? 2 : 1));
        expect(parse_url($pairs->url(1), PHP_URL_FRAGMENT))->toBe('visually-similar-photos');
    }

    expect(array_unique($keys))->toHaveCount(25);
});
