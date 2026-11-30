<?php

namespace App\Http\Responses;

use Illuminate\Http\Request;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpFoundation\Response;

class ScripturePngResponse
{
    /**
     * Strong ETag, quoted, equal to the sha256 of the PNG body.
     * Metadata checksums use the same digest prefixed with "sha256:".
     */
    public function make(Request $request, string $bytes): Response
    {
        $hash = hash('sha256', $bytes);
        $etag = '"'.$hash.'"';

        $headers = [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-cache',
            'ETag' => $etag,
        ];

        $response = $this->isNotModified($request, $etag, $hash)
            ? response('', 304, $headers)
            : response($bytes, 200, $headers);

        return self::noCache($response);
    }

    /**
     * Symfony appends ", private" whenever Cache-Control does not name
     * public or private. The Kindle contract is the literal no-cache token.
     */
    public static function noCache(Response $response): Response
    {
        $headers = new ReflectionProperty(HeaderBag::class, 'headers');
        $values = $headers->getValue($response->headers);
        $values['cache-control'] = ['no-cache'];
        $headers->setValue($response->headers, $values);

        $control = new ReflectionProperty(HeaderBag::class, 'cacheControl');
        $control->setValue($response->headers, ['no-cache' => true]);

        return $response;
    }

    public static function checksum(string $bytes): string
    {
        return 'sha256:'.hash('sha256', $bytes);
    }

    private function isNotModified(Request $request, string $etag, string $hash): bool
    {
        if (! $request->headers->has('If-None-Match')) {
            return false;
        }

        $header = trim((string) $request->headers->get('If-None-Match'));

        if ($header === '*') {
            return true;
        }

        foreach (preg_split('/\s*,\s*/', $header) ?: [] as $candidate) {
            $candidate = trim($candidate);

            if (str_starts_with($candidate, 'W/')) {
                continue;
            }

            if ($candidate === $etag || $candidate === $hash) {
                return true;
            }
        }

        return false;
    }
}
