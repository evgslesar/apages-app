<?php

use App\Services\MediaOptimizerService;
use Illuminate\Support\Facades\File;

/**
 * Write a gradient PNG fixture of the requested size.
 */
function mediaFixture(string $name, int $width, int $height): string
{
    $directory = storage_path('app/testing/media');
    File::ensureDirectoryExists($directory);

    $path = $directory.'/'.$name;
    $image = imagecreatetruecolor($width, $height);

    for ($y = 0; $y < $height; $y += 4) {
        $color = imagecolorallocate($image, ($y * 7) % 256, ($y * 3) % 256, 120);
        imagefilledrectangle($image, 0, $y, $width - 1, min($height - 1, $y + 3), $color);
    }

    imagepng($image, $path);
    imagedestroy($image);

    return $path;
}

afterEach(function () {
    File::deleteDirectory(storage_path('app/testing/media'));
});

test('images are converted to webp and capped at the maximum width', function () {
    $source = mediaFixture('large.png', 2400, 1200);

    $result = (new MediaOptimizerService)->optimize($source);

    expect($result)->toBeString()->toEndWith('.webp')
        ->and(is_file($result))->toBeTrue();

    $info = getimagesize($result) ?: [];

    expect($info[2] ?? null)->toBe(IMAGETYPE_WEBP)
        ->and($info[0] ?? null)->toBe(1200)
        ->and($info[1] ?? null)->toBe(600);
});

test('small images keep their dimensions', function () {
    $source = mediaFixture('small.png', 300, 200);

    $result = (new MediaOptimizerService)->optimize($source);
    $info = getimagesize($result) ?: [];

    expect($info[0] ?? null)->toBe(300)
        ->and($info[1] ?? null)->toBe(200)
        ->and($info[2] ?? null)->toBe(IMAGETYPE_WEBP);
});

test('uniqualized images get a different file hash than each other', function () {
    $source = mediaFixture('unique.png', 200, 120);
    $service = new MediaOptimizerService;
    $directory = storage_path('app/testing/media');

    $first = $service->optimize($source, $directory.'/first.webp', uniqualize: true);
    $second = $service->optimize($source, $directory.'/second.webp', uniqualize: true);

    expect(hash_file('sha256', $first))->not->toBe(hash_file('sha256', $second));
});

test('uniqualized images differ from a plain encode and still decode', function () {
    $source = mediaFixture('decode.png', 200, 120);
    $service = new MediaOptimizerService;
    $directory = storage_path('app/testing/media');

    $plain = $service->optimize($source, $directory.'/plain.webp');
    $unique = $service->optimize($source, $directory.'/unique.webp', uniqualize: true);

    expect(hash_file('sha256', $unique))->not->toBe(hash_file('sha256', $plain));

    $info = getimagesize($unique) ?: [];

    expect($info[2] ?? null)->toBe(IMAGETYPE_WEBP)
        ->and($info[0] ?? null)->toBe(200)
        ->and($info[1] ?? null)->toBe(120);

    $decoded = imagecreatefromwebp($unique);

    expect($decoded)->toBeInstanceOf(GdImage::class)
        ->and(imagesx($decoded))->toBe(200)
        ->and(imagesy($decoded))->toBe(120);

    imagedestroy($decoded);
});

test('the optimizer rejects files that are not images', function () {
    $path = storage_path('app/testing/media/notes.txt');
    File::ensureDirectoryExists(dirname($path));
    File::put($path, 'not an image');

    expect(fn () => (new MediaOptimizerService)->optimize($path))
        ->toThrow(RuntimeException::class, 'Unsupported image format');
});

test('the optimizer rejects a missing file', function () {
    expect(fn () => (new MediaOptimizerService)->optimize(storage_path('app/testing/media/missing.png')))
        ->toThrow(RuntimeException::class, 'Image not found');
});
