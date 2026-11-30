<?php

namespace Tests;

use Carbon\Carbon;
use GdImage;

abstract class ScriptureTestCase extends TestCase
{
    protected string $scriptureDir;

    protected string $cacheDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scriptureDir = sys_get_temp_dir().'/scripture-'.bin2hex(random_bytes(4));
        $this->cacheDir = sys_get_temp_dir().'/scripture-cache-'.bin2hex(random_bytes(4));
        mkdir($this->scriptureDir);
        mkdir($this->cacheDir);

        config([
            'app.timezone' => 'America/Chicago',
            'scripture.path' => $this->scriptureDir,
            'scripture.fallback' => '',
            'scripture.width' => null,
            'scripture.height' => null,
            'scripture.grayscale' => false,
            'scripture.dither' => false,
            'scripture.background' => 'white',
            'scripture.refresh_interval' => 86400,
            'scripture.preview_token' => '',
            'scripture.cache_path' => $this->cacheDir,
        ]);

        $this->freeze('2026-12-05 12:00:00', 'America/Chicago');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->deleteTree($this->scriptureDir);
        $this->deleteTree($this->cacheDir);

        parent::tearDown();
    }

    protected function freeze(string $moment, string $timezone = 'America/Chicago'): void
    {
        Carbon::setTestNow(Carbon::parse($moment, $timezone));
    }

    protected function placeFixture(string $filename, string $fixture = 'sample-red.png'): string
    {
        $destination = $this->scriptureDir.'/'.$filename;
        copy(base_path('tests/fixtures/'.$fixture), $destination);

        return $destination;
    }

    protected function writePng(string $filename, int $red, int $green, int $blue, int $width = 4, int $height = 2): string
    {
        $image = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($image, $red, $green, $blue);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $color);
        $path = $this->scriptureDir.'/'.$filename;
        imagepng($image, $path);
        imagedestroy($image);

        return $path;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    protected function pixel(string $png, int $x, int $y): array
    {
        $image = imagecreatefromstring($png);

        $this->assertInstanceOf(GdImage::class, $image);

        $rgb = imagecolorat($image, $x, $y);
        imagedestroy($image);

        return [($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255];
    }

    /**
     * JPEG encoding shifts a channel by a couple of levels. Orientation checks
     * care which pixel moved, not the exact codec value.
     *
     * @param  array{0: int, 1: int, 2: int}  $actual
     * @param  array{0: int, 1: int, 2: int}  $expected
     */
    protected function assertColorClose(array $actual, array $expected, int $tolerance = 8): void
    {
        foreach ([0, 1, 2] as $channel) {
            $this->assertLessThanOrEqual(
                $tolerance,
                abs($actual[$channel] - $expected[$channel]),
                'Color channel '.$channel.' was '.$actual[$channel].', expected '.$expected[$channel].'.',
            );
        }
    }

    /**
     * @return array{0: int, 1: int}
     */
    protected function dimensions(string $png): array
    {
        $info = getimagesizefromstring($png);

        $this->assertIsArray($info);

        return [$info[0], $info[1]];
    }

    protected function placeSchedule(): void
    {
        $this->placeFixture('2026-12-01.png', 'sample-red.png');
        $this->placeFixture('2026-12-15.png', 'sample-blue.png');
        $this->placeFixture('2026-12-29.png', 'sample-red.png');
    }

    private function deleteTree(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = scandir($directory);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory.'/'.$item;

            if (is_dir($path) && ! is_link($path)) {
                $this->deleteTree($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }
}
