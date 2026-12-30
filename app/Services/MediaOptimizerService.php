<?php

namespace App\Services;

use GdImage;
use RuntimeException;

/**
 * Converts uploaded images to WebP, caps their width, and can shift the file
 * hash so every landing copy serves a byte-unique image.
 */
class MediaOptimizerService
{
    public const DEFAULT_MAX_WIDTH = 1200;

    public const DEFAULT_QUALITY = 82;

    /**
     * Re-encoding through GD drops EXIF, colour profiles and trailing
     * metadata along with the original format.
     *
     * @var list<int>
     */
    private const SUPPORTED_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    /**
     * Convert an image to WebP and return the path of the written file.
     *
     * WebP quantises a one-level pixel change away, so `$uniqualize` also
     * embeds a random chunk that makes the file hash unique.
     */
    public function optimize(
        string $sourcePath,
        ?string $destinationPath = null,
        int $maxWidth = self::DEFAULT_MAX_WIDTH,
        int $quality = self::DEFAULT_QUALITY,
        bool $uniqualize = false,
    ): string {
        if (! is_file($sourcePath)) {
            throw new RuntimeException('Image not found: '.$sourcePath);
        }

        $info = @getimagesize($sourcePath);

        if ($info === false || ! in_array($info[2], self::SUPPORTED_TYPES, true)) {
            throw new RuntimeException('Unsupported image format: '.$sourcePath);
        }

        $source = $this->decode($sourcePath, $info[2]);
        $canvas = $this->resize($source, max(1, $maxWidth));
        imagedestroy($source);

        if ($uniqualize) {
            $this->shiftCornerPixel($canvas);
        }

        $destination = $destinationPath ?? $this->defaultDestination($sourcePath);
        $this->ensureDirectory($destination);

        $written = imagewebp($canvas, $destination, $this->clampQuality($quality));
        imagedestroy($canvas);

        if (! $written) {
            throw new RuntimeException('Could not write WebP image: '.$destination);
        }

        if ($uniqualize) {
            $this->embedNonce($destination);
        }

        return $destination;
    }

    private function decode(string $path, int $type): GdImage
    {
        $image = match ($type) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($path),
            IMAGETYPE_PNG => imagecreatefrompng($path),
            IMAGETYPE_WEBP => imagecreatefromwebp($path),
            default => false,
        };

        if (! $image instanceof GdImage) {
            throw new RuntimeException('Could not decode image: '.$path);
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        return $image;
    }

    private function resize(GdImage $source, int $maxWidth): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $targetWidth = max(1, min($width, $maxWidth));
        $targetHeight = max(1, (int) round($height * $targetWidth / $width));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);

        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);

        if ($transparent !== false) {
            imagefilledrectangle($canvas, 0, 0, $targetWidth - 1, $targetHeight - 1, $transparent);
        }

        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        imagealphablending($canvas, true);

        return $canvas;
    }

    /**
     * Nudge a single channel of one corner pixel, clamping the direction so
     * the value always changes.
     */
    private function shiftCornerPixel(GdImage $image): void
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $x = random_int(0, 1) === 0 ? 0 : $width - 1;
        $y = random_int(0, 1) === 0 ? 0 : $height - 1;

        $color = imagecolorat($image, $x, $y);

        $alpha = ($color >> 24) & 0x7F;
        $channels = [($color >> 16) & 0xFF, ($color >> 8) & 0xFF, $color & 0xFF];
        $channel = random_int(0, 2);
        $delta = random_int(0, 1) === 0 ? -1 : 1;

        if ($channels[$channel] === 0) {
            $delta = 1;
        } elseif ($channels[$channel] === 255) {
            $delta = -1;
        }

        $channels[$channel] = max(0, min(255, $channels[$channel] + $delta));

        $pixel = imagecolorallocatealpha($image, $channels[0], $channels[1], $channels[2], $alpha);

        if ($pixel !== false) {
            imagesetpixel($image, $x, $y, $pixel);
        }
    }

    private function clampQuality(int $quality): int
    {
        return max(0, min(100, $quality));
    }

    /**
     * Append an unknown WebP chunk carrying random bytes.
     *
     * The container specification places metadata after the image data and
     * requires decoders to skip chunks they do not recognise, so the image
     * stays valid while every copy gets its own hash.
     */
    private function embedNonce(string $path): void
    {
        $data = @file_get_contents($path);

        if (! is_string($data) || strlen($data) < 12 || substr($data, 0, 4) !== 'RIFF' || substr($data, 8, 4) !== 'WEBP') {
            throw new RuntimeException('Could not embed the uniqueness chunk into '.$path);
        }

        $payload = random_bytes(8);
        $data .= 'UNIQ'.pack('V', strlen($payload)).$payload;
        $data = substr_replace($data, pack('V', strlen($data) - 8), 4, 4);

        if (@file_put_contents($path, $data) === false) {
            throw new RuntimeException('Could not write the uniqueness chunk into '.$path);
        }
    }

    private function defaultDestination(string $sourcePath): string
    {
        $directory = dirname($sourcePath);
        $name = pathinfo($sourcePath, PATHINFO_FILENAME);
        $prefix = $directory === '.' || $directory === '' ? '' : $directory.DIRECTORY_SEPARATOR;

        return $prefix.$name.'.webp';
    }

    private function ensureDirectory(string $destination): void
    {
        $directory = dirname($destination);

        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Could not create directory: '.$directory);
        }
    }
}
