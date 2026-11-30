<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ScriptureTestCase;

class ScriptureSelectionTest extends ScriptureTestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: ?string}>
     */
    public static function scheduleProvider(): array
    {
        return [
            'december 5' => ['2026-12-05', '2026-12-01', '2026-12-15'],
            'december 14' => ['2026-12-14', '2026-12-01', '2026-12-15'],
            'december 15' => ['2026-12-15', '2026-12-15', '2026-12-29'],
            'december 22' => ['2026-12-22', '2026-12-15', '2026-12-29'],
        ];
    }

    #[DataProvider('scheduleProvider')]
    public function test_selection_follows_image_dates(string $today, string $active, ?string $next): void
    {
        $this->placeSchedule();
        $this->freeze($today.' 15:00:00');

        $this->getJson('/api/scripture/current')
            ->assertOk()
            ->assertExactJson([
                'date' => $active,
                'filename' => $active.'.png',
                'image_url' => url('/api/scripture/current.png'),
                'next_rotation' => $next,
                'refresh_interval' => 86400,
                'checksum' => 'sha256:'.hash('sha256', $this->get('/api/scripture/current.png')->getContent()),
            ]);
    }

    public function test_future_images_are_excluded_and_invalid_filenames_are_ignored(): void
    {
        $this->placeFixture('2026-12-01.png', 'sample-red.png');
        $this->placeFixture('2026-12-15.png', 'sample-blue.png');
        $this->placeFixture('notes.txt', 'sample-red.png');
        $this->placeFixture('2026-13-01.png', 'sample-blue.png');
        $this->placeFixture('2026-02-31.png', 'sample-blue.png');
        $this->placeFixture('2026-12-01.txt', 'sample-blue.png');
        $this->placeFixture('scripture.png', 'sample-blue.png');
        $this->placeFixture('12-01-2026.png', 'sample-blue.png');
        file_put_contents($this->scriptureDir.'/readme.txt', 'not an image');

        $this->freeze('2026-12-14 12:00:00');

        $this->getJson('/api/scripture/current')
            ->assertOk()
            ->assertJsonPath('date', '2026-12-01')
            ->assertJsonPath('filename', '2026-12-01.png')
            ->assertJsonPath('next_rotation', '2026-12-15');

        $body = $this->get('/api/scripture/current.png')->assertOk()->getContent();
        $this->assertSame([255, 0, 0], $this->pixel($body, 0, 0));
    }

    public function test_uppercase_and_jpeg_filenames_are_accepted_and_png_wins_the_same_date(): void
    {
        $this->writePng('2026-12-01.jpg', 0, 0, 255);
        $jpeg = $this->scriptureDir.'/2026-12-01.jpg';
        $image = imagecreatefrompng($jpeg);
        imagejpeg($image, $jpeg, 100);
        imagedestroy($image);

        $this->placeFixture('2026-12-01.PNG', 'sample-red.png');
        $this->freeze('2026-12-10 12:00:00');

        $this->getJson('/api/scripture/current')
            ->assertOk()
            ->assertJsonPath('filename', '2026-12-01.PNG')
            ->assertJsonPath('date', '2026-12-01');

        $body = $this->get('/api/scripture/current.png')->assertOk()->getContent();
        $this->assertSame([255, 0, 0], $this->pixel($body, 0, 0));
        $this->assertSame('image/png', $this->get('/api/scripture/current.png')->headers->get('Content-Type'));
    }

    public function test_webp_filenames_are_accepted_when_gd_supports_them(): void
    {
        if (! function_exists('imagewebp') || ! function_exists('imagecreatefromwebp')) {
            $this->markTestSkipped('GD WebP support is not available.');
        }

        $image = imagecreatetruecolor(4, 2);
        imagefilledrectangle($image, 0, 0, 3, 1, imagecolorallocate($image, 0, 180, 0));
        imagewebp($image, $this->scriptureDir.'/2026-12-01.webp', 100);
        imagedestroy($image);

        $response = $this->get('/api/scripture/current.png')->assertOk();
        $response->assertHeader('Content-Type', 'image/png');
        $this->getJson('/api/scripture/current')
            ->assertOk()
            ->assertJsonPath('filename', '2026-12-01.webp');

        $green = $this->pixel($response->getContent(), 0, 0);
        $this->assertGreaterThan(100, $green[1]);
        $this->assertLessThan(80, $green[0]);
        $this->assertLessThan(80, $green[2]);
    }

    public function test_jpeg_without_a_png_sibling_is_served_as_png(): void
    {
        $path = $this->scriptureDir.'/2026-12-01.jpeg';
        $image = imagecreatetruecolor(4, 2);
        imagefilledrectangle($image, 0, 0, 3, 1, imagecolorallocate($image, 0, 0, 255));
        imagejpeg($image, $path, 100);
        imagedestroy($image);

        $body = $this->get('/api/scripture/current.png')->assertOk()->getContent();

        $this->assertSame('image/png', $this->get('/api/scripture/current.png')->headers->get('Content-Type'));
        $this->assertColorClose($this->pixel($body, 0, 0), [0, 0, 255]);
    }

    public function test_expired_schedule_keeps_serving_the_last_image(): void
    {
        $this->placeSchedule();
        $this->freeze('2027-06-01 12:00:00');

        $this->getJson('/api/scripture/current')
            ->assertOk()
            ->assertJsonPath('date', '2026-12-29')
            ->assertJsonPath('filename', '2026-12-29.png')
            ->assertJsonPath('next_rotation', null);
    }

    public function test_missing_directory_returns_404(): void
    {
        config(['scripture.path' => $this->scriptureDir.'/does-not-exist']);

        $this->getJson('/api/scripture/current')
            ->assertNotFound()
            ->assertExactJson([
                'message' => 'No scripture image is available.',
            ]);

        $this->get('/api/scripture/current.png')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function test_empty_directory_returns_404(): void
    {
        $this->getJson('/api/scripture/current')
            ->assertNotFound()
            ->assertJsonPath('message', 'No scripture image is available.');
    }

    public function test_fallback_is_served_when_nothing_is_eligible(): void
    {
        $this->placeFixture('2026-12-15.png', 'sample-blue.png');
        $this->placeFixture('fallback.png', 'sample-red.png');
        config(['scripture.fallback' => 'fallback.png']);
        $this->freeze('2026-12-01 12:00:00');

        $this->getJson('/api/scripture/current')
            ->assertOk()
            ->assertJsonPath('date', null)
            ->assertJsonPath('filename', 'fallback.png')
            ->assertJsonPath('next_rotation', '2026-12-15');

        $body = $this->get('/api/scripture/current.png')->assertOk()->getContent();
        $this->assertSame([255, 0, 0], $this->pixel($body, 0, 0));
    }

    public function test_relative_fallback_cannot_escape_the_scripture_directory(): void
    {
        $secret = dirname($this->scriptureDir).'/secret-fallback.png';
        copy(base_path('tests/fixtures/sample-blue.png'), $secret);
        config(['scripture.fallback' => '../'.basename($secret)]);

        try {
            $this->get('/api/scripture/current.png')->assertNotFound();
            $this->getJson('/api/scripture/current')->assertNotFound();
        } finally {
            @unlink($secret);
        }
    }

    public function test_absolute_fallback_path_is_served(): void
    {
        $fallback = dirname($this->scriptureDir).'/absolute-fallback.png';
        copy(base_path('tests/fixtures/sample-blue.png'), $fallback);
        config(['scripture.fallback' => $fallback]);

        try {
            $body = $this->get('/api/scripture/current.png')->assertOk()->getContent();
            $this->assertSame([0, 0, 255], $this->pixel($body, 0, 0));
            $this->getJson('/api/scripture/current')
                ->assertOk()
                ->assertJsonPath('filename', 'absolute-fallback.png')
                ->assertJsonPath('date', null);
        } finally {
            @unlink($fallback);
        }
    }

    public function test_symlink_outside_the_scripture_directory_is_ignored(): void
    {
        $secret = dirname($this->scriptureDir).'/linked-secret.png';
        copy(base_path('tests/fixtures/sample-blue.png'), $secret);
        symlink($secret, $this->scriptureDir.'/2026-12-01.png');

        try {
            $this->get('/api/scripture/current.png')->assertNotFound();
            $this->get('/preview/2026-12-01')->assertNotFound();
        } finally {
            @unlink($secret);
        }
    }

    public function test_timezone_boundary_between_utc_and_chicago(): void
    {
        $this->placeFixture('2026-12-01.png', 'sample-red.png');
        $this->placeFixture('2026-12-15.png', 'sample-blue.png');

        // 05:00 UTC is still December 14 in America/Chicago (CST, UTC-6).
        $this->freeze('2026-12-15 05:00:00', 'UTC');
        config(['app.timezone' => 'America/Chicago']);

        $this->getJson('/api/scripture/current')
            ->assertOk()
            ->assertJsonPath('date', '2026-12-01')
            ->assertJsonPath('filename', '2026-12-01.png');

        config(['app.timezone' => 'UTC']);

        $this->getJson('/api/scripture/current')
            ->assertOk()
            ->assertJsonPath('date', '2026-12-15')
            ->assertJsonPath('filename', '2026-12-15.png');

        // 06:00 UTC is midnight in Chicago, so December 15 is eligible there too.
        $this->freeze('2026-12-15 06:00:00', 'UTC');
        config(['app.timezone' => 'America/Chicago']);

        $this->getJson('/api/scripture/current')
            ->assertOk()
            ->assertJsonPath('date', '2026-12-15');
    }

    public function test_original_artwork_is_not_modified(): void
    {
        $path = $this->placeFixture('2026-12-01.png');
        $before = hash_file('sha256', $path);
        $mtime = filemtime($path);

        config([
            'scripture.width' => 8,
            'scripture.height' => 8,
            'scripture.grayscale' => true,
            'scripture.dither' => true,
        ]);

        $this->get('/api/scripture/current.png')->assertOk();

        $this->assertSame($before, hash_file('sha256', $path));
        $this->assertSame($mtime, filemtime($path));
    }

    public function test_refresh_interval_comes_from_configuration(): void
    {
        $this->placeFixture('2026-12-01.png');
        config(['scripture.refresh_interval' => 43200]);

        $this->getJson('/api/scripture/current')
            ->assertOk()
            ->assertJsonPath('refresh_interval', 43200);
    }
}
