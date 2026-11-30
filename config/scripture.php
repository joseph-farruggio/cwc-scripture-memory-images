<?php

$width = env('DISPLAY_WIDTH');
$height = env('DISPLAY_HEIGHT');

return [

    /*
    |--------------------------------------------------------------------------
    | Scripture image directory
    |--------------------------------------------------------------------------
    |
    | Relative paths are resolved from storage/app. Absolute paths are used
    | as given. Drop dated artwork into this directory; no code change needed.
    |
    */

    'path' => env('SCRIPTURE_IMAGE_PATH', 'scripture'),

    /*
    |--------------------------------------------------------------------------
    | Fallback image
    |--------------------------------------------------------------------------
    |
    | A filename inside the scripture directory, or an absolute path. Empty
    | means the API returns 404 when no dated image is eligible yet.
    |
    */

    'fallback' => env('SCRIPTURE_FALLBACK_IMAGE', ''),

    /*
    |--------------------------------------------------------------------------
    | Display processing
    |--------------------------------------------------------------------------
    |
    | Width and height are both required before the image is resized. When
    | either value is empty the original pixel size is kept (after format,
    | orientation, grayscale, and dither). The image is fitted inside the
    | canvas and padded; it is never cropped.
    |
    */

    'width' => ($width === null || $width === '') ? null : (int) $width,

    'height' => ($height === null || $height === '') ? null : (int) $height,

    'grayscale' => filter_var(env('DISPLAY_GRAYSCALE', true), FILTER_VALIDATE_BOOLEAN),

    'dither' => filter_var(env('DISPLAY_DITHER', false), FILTER_VALIDATE_BOOLEAN),

    'background' => env('DISPLAY_BACKGROUND', 'white'),

    /*
    |--------------------------------------------------------------------------
    | Advisory refresh interval
    |--------------------------------------------------------------------------
    |
    | Seconds. The Kindle client decides its own wake schedule; this value is
    | only reported by the metadata endpoint.
    |
    */

    'refresh_interval' => (int) env('DISPLAY_REFRESH_INTERVAL', 86400),

    /*
    |--------------------------------------------------------------------------
    | Future-preview token
    |--------------------------------------------------------------------------
    |
    | When non-empty, GET /preview/{date} and GET /preview/{date}.png require
    | this token via ?token= or the X-Preview-Token header. The current
    | scripture URL stays public. Empty leaves future previews open.
    |
    */

    'preview_token' => (string) env('PREVIEW_TOKEN', ''),

    /*
    | Processed PNGs. Safe to delete; files are rebuilt on the next request.
    | The cache key is not configurable.
    |
    */

    'cache_path' => storage_path('app/scripture-cache'),

];
