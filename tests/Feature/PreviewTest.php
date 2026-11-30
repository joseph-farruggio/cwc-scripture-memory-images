<?php

namespace Tests\Feature;

use Tests\ScriptureTestCase;

class PreviewTest extends ScriptureTestCase
{
    public function test_home_page_shows_the_current_image(): void
    {
        $this->placeSchedule();

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Current scripture', false);
        $response->assertSee('2026-12-01', false);
        $response->assertSee('2026-12-01.png', false);
        $response->assertSee('/api/scripture/current.png', false);
        $response->assertDontSee('<script', false);
        $this->assertStringNotContainsString('<?php', $response->getContent());
    }

    public function test_home_page_is_404_when_no_image_is_available(): void
    {
        $this->get('/')
            ->assertNotFound()
            ->assertSee('No scripture image is available.', false);
    }

    public function test_future_preview_shows_that_date_rather_than_the_current_image(): void
    {
        $this->placeFixture('2026-12-01.png', 'sample-red.png');
        $this->placeFixture('2026-12-29.png', 'sample-blue.png');

        $page = $this->get('/preview/2026-12-29');
        $page->assertOk();
        $page->assertSee('Preview', false);
        $page->assertSee('2026-12-29', false);
        $page->assertSee('2026-12-29.png', false);
        $page->assertSee('/preview/2026-12-29.png', false);
        $page->assertDontSee('<script', false);

        $preview = $this->get('/preview/2026-12-29.png')->assertOk();
        $preview->assertHeader('Content-Type', 'image/png');
        $this->assertSame([0, 0, 255], $this->pixel($preview->getContent(), 0, 0));

        $current = $this->get('/api/scripture/current.png')->assertOk();
        $this->assertSame([255, 0, 0], $this->pixel($current->getContent(), 0, 0));
        $this->assertNotSame($preview->getContent(), $current->getContent());
    }

    public function test_preview_of_a_date_with_no_image_is_404(): void
    {
        $this->placeFixture('2026-12-01.png');

        $this->get('/preview/2026-12-02')
            ->assertNotFound()
            ->assertSee('No scripture image is available.', false);

        $this->get('/preview/2026-02-31')->assertNotFound();
        $this->get('/preview/2026-12-02.png')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function test_preview_token_gates_future_routes_only(): void
    {
        $this->placeFixture('2026-12-01.png', 'sample-red.png');
        $this->placeFixture('2026-12-29.png', 'sample-blue.png');
        config(['scripture.preview_token' => 'shed-token']);

        $this->get('/')->assertOk();
        $this->get('/api/scripture/current.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/api/scripture/current')->assertOk();

        $this->get('/preview/2026-12-29')->assertForbidden()->assertSee('Invalid preview token.');
        $this->get('/preview/2026-12-29.png')->assertForbidden();
        $this->get('/preview/2026-12-29?token=wrong')->assertForbidden();

        $byQuery = $this->get('/preview/2026-12-29.png?token=shed-token')->assertOk();
        $byQuery->assertHeader('Content-Type', 'image/png');
        $this->assertSame([0, 0, 255], $this->pixel($byQuery->getContent(), 0, 0));

        $this->get('/preview/2026-12-29', [
            'X-Preview-Token' => 'shed-token',
        ])->assertOk()->assertSee('/preview/2026-12-29.png?token=shed-token', false);

        $this->get('/preview/2026-12-29.png', [
            'X-Preview-Token' => 'shed-token',
        ])->assertOk();
    }

    public function test_empty_preview_token_leaves_future_previews_open(): void
    {
        $this->placeFixture('2026-12-29.png', 'sample-blue.png');
        config(['scripture.preview_token' => '']);

        $this->get('/preview/2026-12-29')->assertOk();
        $this->get('/preview/2026-12-29.png')->assertOk();
    }

    public function test_preview_routes_reject_directory_traversal(): void
    {
        $secretDirectory = sys_get_temp_dir().'/scripture-secret-'.bin2hex(random_bytes(4));
        mkdir($secretDirectory);
        $secret = $secretDirectory.'/secret.txt';
        file_put_contents($secret, 'TOP-SECRET-BYTES');
        copy(base_path('tests/fixtures/sample-blue.png'), $secretDirectory.'/secret.png');

        $payloads = [
            '/preview/../secret.txt',
            '/preview/..%2F..%2Fsecret.txt',
            '/preview/%2e%2e/%2e%2e/etc/passwd',
            '/preview/%2e%2e%2f%2e%2e%2fetc%2fpasswd',
            '/preview/2026-12-01/../../.env',
            '/preview/....//....//etc/passwd',
            '/preview/%252e%252e%252f.secret',
            '/preview/not-a-date',
            '/preview/2026-12-01.png.bak',
            '/preview/'.rawurlencode('/etc/passwd'),
            '/preview/%00',
            '/preview/2026-12-01%00.png',
            '/preview/20261301',
            '/preview/2026-12-1',
            '/preview//etc/passwd',
            '/preview/'.rawurlencode('..\\..\\etc\\passwd'),
        ];

        try {
            foreach ($payloads as $path) {
                $response = $this->get($path);
                $response->assertNotFound();
                $this->assertStringNotContainsString('TOP-SECRET-BYTES', $response->getContent());
            }
        } finally {
            @unlink($secret);
            @unlink($secretDirectory.'/secret.png');
            @rmdir($secretDirectory);
        }
    }
}
