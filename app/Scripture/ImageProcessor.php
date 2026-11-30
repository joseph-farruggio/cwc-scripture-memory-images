<?php

namespace App\Scripture;

use GdImage;
use RuntimeException;

class ImageProcessor
{
    /**
     * Bump when the encoded pixels change so existing cache files are ignored.
     */
    private const CACHE_VERSION = 'v1';

    /**
     * Return PNG bytes for the source file. Cache key includes a hash of the
     * source bytes plus width, height, grayscale, dither, and background, so
     * a new file or a processing change cannot reuse an old render. Original
     * artwork is only read.
     */
    public function process(string $sourcePath): string
    {
        $cacheFile = $this->cacheFile($sourcePath);

        if (is_file($cacheFile)) {
            $cached = file_get_contents($cacheFile);

            if ($cached !== false && $cached !== '') {
                return $cached;
            }
        }

        $bytes = $this->render($sourcePath);
        $this->store($cacheFile, $bytes);

        return $bytes;
    }

    public function cacheFile(string $sourcePath): string
    {
        $directory = (string) config('scripture.cache_path');
        $sourceHash = hash_file('sha256', $sourcePath);

        if ($sourceHash === false) {
            throw new RuntimeException('Unable to read scripture image.');
        }

        $key = hash('sha256', implode('|', [
            self::CACHE_VERSION,
            $sourceHash,
            (string) ($this->dimension('width') ?? ''),
            (string) ($this->dimension('height') ?? ''),
            $this->flag('grayscale') ? '1' : '0',
            $this->flag('dither') ? '1' : '0',
            strtolower(trim((string) config('scripture.background'))),
        ]));

        return rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$key.'.png';
    }

    private function render(string $sourcePath): string
    {
        $background = $this->parseColor((string) config('scripture.background'));
        $image = $this->load($sourcePath);

        try {
            $image = $this->replace($image, $this->applyOrientation(
                $image,
                $this->orientation($sourcePath),
                $background,
            ));
            $image = $this->replace($image, $this->flatten($image, $background));

            $width = $this->dimension('width');
            $height = $this->dimension('height');

            if ($width !== null && $height !== null) {
                $image = $this->replace($image, $this->fit($image, $width, $height, $background));
            }

            if ($this->flag('grayscale') || $this->flag('dither')) {
                imagefilter($image, IMG_FILTER_GRAYSCALE);
            }

            if ($this->flag('dither')) {
                $this->dither($image);
            }

            imageinterlace($image, false);

            ob_start();
            $written = imagepng($image, null, 9);
            $bytes = ob_get_clean();

            if ($written !== true || ! is_string($bytes) || $bytes === '') {
                throw new RuntimeException('Unable to encode scripture image as PNG.');
            }

            return $bytes;
        } finally {
            if ($image instanceof GdImage) {
                imagedestroy($image);
            }
        }
    }

    private function load(string $path): GdImage
    {
        $info = @getimagesize($path);

        if ($info === false) {
            throw new RuntimeException('Unsupported scripture image.');
        }

        $image = match ($info[2]) {
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };

        if (! $image instanceof GdImage) {
            throw new RuntimeException('Unable to read scripture image.');
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        return $image;
    }

    private function orientation(string $path): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }

        $exif = @exif_read_data($path);

        if (! is_array($exif) || ! isset($exif['Orientation'])) {
            return 1;
        }

        $orientation = (int) $exif['Orientation'];

        return ($orientation >= 1 && $orientation <= 8) ? $orientation : 1;
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $background
     */
    private function applyOrientation(GdImage $image, int $orientation, array $background): GdImage
    {
        $rotate = function (GdImage $image, float $angle) use ($background): GdImage {
            $color = imagecolorallocate($image, $background[0], $background[1], $background[2]);
            $rotated = imagerotate($image, $angle, $color === false ? 0 : $color);

            return $rotated instanceof GdImage ? $rotated : $image;
        };

        return match ($orientation) {
            2 => $this->flip($image, IMG_FLIP_HORIZONTAL),
            3 => $rotate($image, 180),
            4 => $this->flip($image, IMG_FLIP_VERTICAL),
            5 => $rotate($this->flip($image, IMG_FLIP_VERTICAL), -90),
            6 => $rotate($image, -90),
            7 => $rotate($this->flip($image, IMG_FLIP_HORIZONTAL), -90),
            8 => $rotate($image, 90),
            default => $image,
        };
    }

    private function flip(GdImage $image, int $mode): GdImage
    {
        imageflip($image, $mode);

        return $image;
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $background
     */
    private function flatten(GdImage $source, array $background): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $canvas = imagecreatetruecolor($width, $height);

        if (! $canvas instanceof GdImage) {
            throw new RuntimeException('Unable to prepare scripture image.');
        }

        $color = imagecolorallocate($canvas, $background[0], $background[1], $background[2]);
        imagefilledrectangle($canvas, 0, 0, $width, $height, $color === false ? 0 : $color);
        imagealphablending($canvas, true);
        imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);

        return $canvas;
    }

    /**
     * Scale the whole image so it fits inside the canvas, then center it.
     * The source rectangle is copied in full, so text and borders are not cropped.
     *
     * @param  array{0: int, 1: int, 2: int}  $background
     */
    private function fit(GdImage $source, int $targetWidth, int $targetHeight, array $background): GdImage
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min($targetWidth / $sourceWidth, $targetHeight / $sourceHeight);
        $newWidth = min($targetWidth, max(1, (int) round($sourceWidth * $scale)));
        $newHeight = min($targetHeight, max(1, (int) round($sourceHeight * $scale)));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        if (! $canvas instanceof GdImage) {
            throw new RuntimeException('Unable to prepare scripture canvas.');
        }

        $color = imagecolorallocate($canvas, $background[0], $background[1], $background[2]);
        imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $color === false ? 0 : $color);

        $destinationX = (int) floor(($targetWidth - $newWidth) / 2);
        $destinationY = (int) floor(($targetHeight - $newHeight) / 2);

        imagecopyresampled(
            $canvas,
            $source,
            $destinationX,
            $destinationY,
            0,
            0,
            $newWidth,
            $newHeight,
            $sourceWidth,
            $sourceHeight,
        );

        return $canvas;
    }

    /**
     * Floyd–Steinberg dither to black and white. The image is already grayscale.
     */
    private function dither(GdImage $image): void
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $pixels = [];

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $pixels[$y][$x] = (float) ((imagecolorat($image, $x, $y) >> 16) & 0xFF);
            }
        }

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $old = $pixels[$y][$x];
                $new = $old < 128 ? 0.0 : 255.0;
                $pixels[$y][$x] = $new;
                $error = $old - $new;

                $this->diffuse($pixels, $x + 1, $y, $error * 7 / 16, $width, $height);
                $this->diffuse($pixels, $x - 1, $y + 1, $error * 3 / 16, $width, $height);
                $this->diffuse($pixels, $x, $y + 1, $error * 5 / 16, $width, $height);
                $this->diffuse($pixels, $x + 1, $y + 1, $error * 1 / 16, $width, $height);
            }
        }

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $value = (int) $pixels[$y][$x];
                imagesetpixel($image, $x, $y, ($value << 16) | ($value << 8) | $value);
            }
        }
    }

    /**
     * @param  array<int, array<int, float>>  $pixels
     */
    private function diffuse(array &$pixels, int $x, int $y, float $error, int $width, int $height): void
    {
        if ($x < 0 || $y < 0 || $x >= $width || $y >= $height) {
            return;
        }

        $pixels[$y][$x] = max(0.0, min(255.0, $pixels[$y][$x] + $error));
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function parseColor(string $value): array
    {
        $value = strtolower(trim($value));

        $named = [
            'white' => [255, 255, 255],
            'black' => [0, 0, 0],
            'gray' => [128, 128, 128],
            'grey' => [128, 128, 128],
        ];

        if (isset($named[$value])) {
            return $named[$value];
        }

        if (preg_match('/\A#?([0-9a-f]{6})\z/', $value, $matches)) {
            return [
                hexdec(substr($matches[1], 0, 2)),
                hexdec(substr($matches[1], 2, 2)),
                hexdec(substr($matches[1], 4, 2)),
            ];
        }

        if (preg_match('/\A#?([0-9a-f]{3})\z/', $value, $matches)) {
            return [
                hexdec(str_repeat($matches[1][0], 2)),
                hexdec(str_repeat($matches[1][1], 2)),
                hexdec(str_repeat($matches[1][2], 2)),
            ];
        }

        return [255, 255, 255];
    }

    private function dimension(string $key): ?int
    {
        $value = config('scripture.'.$key);

        if ($value === null || $value === '') {
            return null;
        }

        $dimension = (int) $value;

        return $dimension > 0 ? $dimension : null;
    }

    private function flag(string $key): bool
    {
        return filter_var(config('scripture.'.$key), FILTER_VALIDATE_BOOLEAN);
    }

    private function replace(GdImage $current, GdImage $next): GdImage
    {
        if ($next !== $current) {
            imagedestroy($current);
        }

        return $next;
    }

    private function store(string $cacheFile, string $bytes): void
    {
        $directory = dirname($cacheFile);

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException('Unable to create scripture cache directory.');
        }

        $temporary = $cacheFile.'.'.bin2hex(random_bytes(4)).'.tmp';

        if (file_put_contents($temporary, $bytes, LOCK_EX) === false) {
            throw new RuntimeException('Unable to write scripture cache.');
        }

        if (! rename($temporary, $cacheFile)) {
            @unlink($temporary);

            throw new RuntimeException('Unable to store scripture cache.');
        }
    }
}
