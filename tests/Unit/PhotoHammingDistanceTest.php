<?php

use App\Services\CompareListingPhotos;

test('photo hash distances count differing bits without integer overflow', function (string $first, string $second, int $expected) {
    expect((new CompareListingPhotos)->hammingDistance($first, $second))->toBe($expected);
})->with([
    'identical' => ['0000000000000000', '0000000000000000', 0],
    'one bit' => ['0000000000000000', '0000000000000001', 1],
    'eight bits' => ['0000000000000000', '00000000000000ff', 8],
    'distributed bits' => ['0000000000000000', 'f0f0f0f0f0f0f0f0', 32],
    'all bits' => ['0000000000000000', 'ffffffffffffffff', 64],
    'complement' => ['0123456789abcdef', 'fedcba9876543210', 64],
    'case independent' => ['abcdef0123456789', 'ABCDEF0123456789', 0],
]);

test('malformed photo hashes are excluded from comparison', function (string $invalid) {
    $comparison = new CompareListingPhotos;

    expect($comparison->hammingDistance($invalid, '0000000000000000'))->toBeNull();
    expect($comparison->hammingDistance('0000000000000000', $invalid))->toBeNull();
})->with(['', 'short', '000000000000000', '00000000000000000', 'gggggggggggggggg', "0000000000000000\n"]);
