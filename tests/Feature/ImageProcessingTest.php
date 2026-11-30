<?php

namespace Tests\Feature;

use Tests\ScriptureTestCase;

class ImageProcessingTest extends ScriptureTestCase
{
    public function test_image_is_fitted_and_padded_without_cropping(): void
    {
        $this->writePng('2026-12-01.png', 255, 0, 0, 4, 2);
        config([
            'scripture.width' => 8,
            'scripture.height' => 8,
            'scripture.background' => 'white',
        ]);

        $body = $this->get('/api/scripture/current.png')->assertOk()->getContent();

        $this->assertSame([8, 8], $this->dimensions($body));
        $this->assertSame([255, 255, 255], $this->pixel($body, 0, 0));
        $this->assertSame([255, 0, 0], $this->pixel($body, 0, 3));
        $this->assertSame([255, 255, 255], $this->pixel($body, 0, 7));
    }

    public function test_dimensions_are_unchanged_unless_both_width_and_height_are_set(): void
    {
        $this->writePng('2026-12-01.png', 255, 0, 0, 4, 2);
        config([
            'scripture.width' => 20,
            'scripture.height' => null,
        ]);

        $body = $this->get('/api/scripture/current.png')->assertOk()->getContent();

        $this->assertSame([4, 2], $this->dimensions($body));
        $this->assertSame([255, 0, 0], $this->pixel($body, 0, 0));
    }

    public function test_grayscale_and_dither_change_pixels(): void
    {
        $image = imagecreatetruecolor(2, 1);
        $gray = imagecolorallocate($image, 100, 100, 100);
        $lighter = imagecolorallocate($image, 200, 200, 200);
        imagesetpixel($image, 0, 0, $gray);
        imagesetpixel($image, 1, 0, $lighter);
        imagepng($image, $this->scriptureDir.'/2026-12-01.png');
        imagedestroy($image);

        config(['scripture.grayscale' => true, 'scripture.dither' => false]);
        $grayBody = $this->get('/api/scripture/current.png')->assertOk()->getContent();
        $this->assertSame([100, 100, 100], $this->pixel($grayBody, 0, 0));
        $this->assertSame([200, 200, 200], $this->pixel($grayBody, 1, 0));

        config(['scripture.dither' => true]);
        $dithered = $this->get('/api/scripture/current.png')->assertOk()->getContent();

        $this->assertNotSame($grayBody, $dithered);
        $this->assertSame([0, 0, 0], $this->pixel($dithered, 0, 0));
        $this->assertContains($this->pixel($dithered, 1, 0)[0], [0, 255]);
    }

    public function test_processed_output_is_cached_until_the_source_or_config_changes(): void
    {
        $source = $this->placeFixture('2026-12-01.png', 'sample-red.png');
        config([
            'scripture.width' => 6,
            'scripture.height' => 6,
            'scripture.grayscale' => true,
        ]);

        $first = $this->get('/api/scripture/current.png')->assertOk()->getContent();
        $cacheFiles = glob($this->cacheDir.'/*.png');
        $this->assertCount(1, $cacheFiles);

        $marker = file_get_contents(base_path('tests/fixtures/sample-blue.png'));
        file_put_contents($cacheFiles[0], $marker);

        $cached = $this->get('/api/scripture/current.png')->assertOk()->getContent();
        $this->assertSame($marker, $cached);
        $this->assertCount(1, glob($this->cacheDir.'/*.png'));

        config(['scripture.width' => 10]);
        $resized = $this->get('/api/scripture/current.png')->assertOk()->getContent();
        $this->assertNotSame($marker, $resized);
        $this->assertSame([10, 6], $this->dimensions($resized));
        $this->assertCount(2, glob($this->cacheDir.'/*.png'));

        config(['scripture.width' => 6]);
        file_put_contents($source, file_get_contents(base_path('tests/fixtures/sample-blue.png')));

        $replaced = $this->get('/api/scripture/current.png')->assertOk()->getContent();
        $this->assertNotSame($marker, $replaced);
        $this->assertNotSame($resized, $replaced);
    }

    public function test_exif_orientation_is_applied(): void
    {
        $path = $this->jpegWithOrientation(6);
        copy($path, $this->scriptureDir.'/2026-12-01.jpg');

        $body = $this->get('/api/scripture/current.png')->assertOk()->getContent();

        // 3x2 image, red at the stored top-left, rotated 90 degrees clockwise.
        $this->assertSame([2, 3], $this->dimensions($body));
        $this->assertColorClose($this->pixel($body, 1, 0), [255, 0, 0]);
        $this->assertColorClose($this->pixel($body, 0, 0), [0, 0, 0]);
    }

    public function test_exif_orientation_eight_and_three_and_two(): void
    {
        copy($this->jpegWithOrientation(8), $this->scriptureDir.'/2026-12-01.jpg');
        $turned = $this->get('/api/scripture/current.png')->assertOk()->getContent();
        $this->assertSame([2, 3], $this->dimensions($turned));
        $this->assertColorClose($this->pixel($turned, 0, 2), [255, 0, 0]);

        unlink($this->scriptureDir.'/2026-12-01.jpg');
        $this->cacheDirClear();
        copy($this->jpegWithOrientation(3), $this->scriptureDir.'/2026-12-01.jpg');
        $upsideDown = $this->get('/api/scripture/current.png')->assertOk()->getContent();
        $this->assertSame([3, 2], $this->dimensions($upsideDown));
        $this->assertColorClose($this->pixel($upsideDown, 2, 1), [255, 0, 0]);

        unlink($this->scriptureDir.'/2026-12-01.jpg');
        $this->cacheDirClear();
        copy($this->jpegWithOrientation(2), $this->scriptureDir.'/2026-12-01.jpg');
        $mirrored = $this->get('/api/scripture/current.png')->assertOk()->getContent();
        $this->assertSame([3, 2], $this->dimensions($mirrored));
        $this->assertColorClose($this->pixel($mirrored, 2, 0), [255, 0, 0]);
        $this->assertColorClose($this->pixel($mirrored, 0, 0), [0, 0, 255]);
    }

    private function cacheDirClear(): void
    {
        foreach (glob($this->cacheDir.'/*') ?: [] as $file) {
            @unlink($file);
        }
    }

    /**
     * 3x2 JPEG:
     *   R G B
     *   K K K
     * with an EXIF orientation tag.
     */
    private function jpegWithOrientation(int $orientation): string
    {
        $image = imagecreatetruecolor(3, 2);
        $red = imagecolorallocate($image, 255, 0, 0);
        $green = imagecolorallocate($image, 0, 255, 0);
        $blue = imagecolorallocate($image, 0, 0, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagesetpixel($image, 0, 0, $red);
        imagesetpixel($image, 1, 0, $green);
        imagesetpixel($image, 2, 0, $blue);
        imagesetpixel($image, 0, 1, $black);
        imagesetpixel($image, 1, 1, $black);
        imagesetpixel($image, 2, 1, $black);

        $plain = $this->scriptureDir.'/plain-orientation.jpg';
        imagejpeg($image, $plain, 100);
        imagedestroy($image);

        $jpeg = file_get_contents($plain);
        $this->assertIsString($jpeg);
        @unlink($plain);

        $tiff = "II\x2A\x00\x08\x00\x00\x00";
        $tiff .= "\x01\x00";
        $tiff .= "\x12\x01";
        $tiff .= "\x03\x00";
        $tiff .= "\x01\x00\x00\x00";
        $tiff .= chr($orientation)."\x00\x00\x00";
        $tiff .= "\x00\x00\x00\x00";
        $payload = "Exif\x00\x00".$tiff;
        $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        $tagged = "\xFF\xD8".$app1.substr($jpeg, 2);
        $path = $this->scriptureDir.'/orientation-'.$orientation.'.jpg';
        file_put_contents($path, $tagged);

        $exif = @exif_read_data($path);
        $this->assertIsArray($exif);
        $this->assertSame($orientation, (int) ($exif['Orientation'] ?? 0));

        return $path;
    }
}
