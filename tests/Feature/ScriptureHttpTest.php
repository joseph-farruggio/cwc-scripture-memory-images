<?php

namespace Tests\Feature;

use Tests\ScriptureTestCase;

class ScriptureHttpTest extends ScriptureTestCase
{
    public function test_current_image_headers_and_conditional_requests(): void
    {
        $this->placeFixture('2026-12-01.png');

        $response = $this->get('/api/scripture/current.png', [
            'Accept' => 'text/html',
        ]);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/png');
        $response->assertHeader('Cache-Control', 'no-cache');
        $response->assertHeaderMissing('Location');
        $response->assertHeaderMissing('Set-Cookie');

        $etag = $response->headers->get('ETag');
        $body = $response->getContent();
        $hash = hash('sha256', $body);

        $this->assertSame('"'.$hash.'"', $etag);
        $this->assertMatchesRegularExpression('/\A"[a-f0-9]{64}"\z/', (string) $etag);
        $this->assertStringStartsWith("\x89PNG", $body);

        $notModified = $this->get('/api/scripture/current.png', [
            'If-None-Match' => $etag,
        ]);
        $notModified->assertStatus(304);
        $notModified->assertHeader('ETag', $etag);
        $notModified->assertHeader('Cache-Control', 'no-cache');
        $this->assertSame('', $notModified->getContent());

        $unquoted = $this->get('/api/scripture/current.png', [
            'If-None-Match' => $hash,
        ]);
        $unquoted->assertStatus(304);

        $mismatch = $this->get('/api/scripture/current.png', [
            'If-None-Match' => '"'.str_repeat('a', 64).'"',
        ]);
        $mismatch->assertOk();
        $this->assertSame($body, $mismatch->getContent());

        $weak = $this->get('/api/scripture/current.png', [
            'If-None-Match' => 'W/'.$etag,
        ]);
        $weak->assertOk();
        $this->assertSame($body, $weak->getContent());
    }

    public function test_metadata_checksum_matches_the_png_body(): void
    {
        $this->placeFixture('2026-12-01.png');
        $this->placeFixture('2026-12-15.png', 'sample-blue.png');

        $image = $this->get('/api/scripture/current.png')->assertOk();
        $hash = hash('sha256', $image->getContent());

        $this->getJson('/api/scripture/current')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-cache')
            ->assertHeaderMissing('Set-Cookie')
            ->assertExactJson([
                'date' => '2026-12-01',
                'filename' => '2026-12-01.png',
                'image_url' => url('/api/scripture/current.png'),
                'next_rotation' => '2026-12-15',
                'refresh_interval' => 86400,
                'checksum' => 'sha256:'.$hash,
            ]);
    }

    public function test_image_url_does_not_redirect(): void
    {
        $this->placeFixture('2026-12-01.png');

        $this->get('/api/scripture/current.png')->assertOk();
        $this->get('/api/scripture/current')->assertOk();
    }
}
