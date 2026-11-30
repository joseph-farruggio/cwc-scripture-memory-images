<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePreviewToken
{
    /**
     * Future artwork previews stay open when PREVIEW_TOKEN is empty.
     * The current scripture routes do not use this middleware.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('scripture.preview_token');

        if ($expected === '') {
            return $next($request);
        }

        $candidates = [];
        $header = $request->headers->get('X-Preview-Token');

        if (is_string($header)) {
            $candidates[] = $header;
        }

        $query = $request->query('token');

        if (is_string($query)) {
            $candidates[] = $query;
        }

        foreach ($candidates as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return $next($request);
            }
        }

        return response('Invalid preview token.', 403, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
