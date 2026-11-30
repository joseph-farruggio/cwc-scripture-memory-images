# Kindle Scripture Display

A small Laravel app that serves scripture artwork to a repurposed Kindle e-ink display.

The Kindle wakes, requests one permanent image URL, and sleeps. Which artwork is active depends on the date in the filename, read in the configured timezone. Nothing on the device has to change when the next image becomes due.

This app does not talk to a particular Kindle jailbreak, firmware, or display utility. It only serves HTTP.

## Requirements

- PHP 8.2 or newer
- Extensions: `gd`, `exif`, `mbstring`, `xml`, `tokenizer`, `ctype`, `fileinfo`
- Composer

Laravel 12 is used because it is the current Laravel release that still runs on PHP 8.2. Image processing uses PHP GD. There is no database, no JavaScript frontend, no user accounts, and no queue worker.

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan serve
```

`npm` is not required. The app does not need `php artisan migrate`.

Put images in `storage/app/scripture/` (see below), then open:

- http://127.0.0.1:8000/ — current artwork
- http://127.0.0.1:8000/api/scripture/current.png — the URL the Kindle should request
- http://127.0.0.1:8000/api/scripture/current — JSON metadata

`tests/fixtures/` contains two tiny PNGs used by the test suite. They are not production artwork.

## Adding scripture images

Drop files directly into the scripture directory. The default directory is `storage/app/scripture/`, relative to `storage/app/`. No code change and no database update is required.

```text
storage/app/scripture/
├── 2026-12-01.png
├── 2026-12-15.png
├── 2026-12-29.png
└── 2027-01-12.png
```

The filename is the date that image becomes active, `YYYY-MM-DD`, plus `.png`, `.jpg`, `.jpeg`, or `.webp`. PNG is the primary format. Matching is case-insensitive for the extension. Files that do not match that pattern are ignored, including impossible dates such as `2026-02-31`.

On a given day the app serves the file with the latest date that is not in the future. It keeps serving that file until the next dated file is due. The gap between files does not have to be 14 days. When the last file's date has passed, that file stays up indefinitely.

If two files share a date, PNG is preferred, then WebP, then JPG, then JPEG.

Do not put images in subfolders. Do not edit the files in place from the app; it only reads them. Replacing a file with new bytes is enough for the next request to pick up the change.

On the server, copying image files into this directory is content, not an application deploy.

## API

### `GET /api/scripture/current.png`

Returns the processed PNG bytes. The URL never changes and does not redirect. No cookies and no authentication.

```http
Content-Type: image/png
Cache-Control: no-cache
ETag: "64-character-sha256-hex"
```

The ETag is a strong validator: a quoted sha256 of the PNG body actually returned (the processed image, not the original file).

```bash
curl -D - -o current.png http://127.0.0.1:8000/api/scripture/current.png
curl -D - -o /dev/null -H 'If-None-Match: "PASTE_THE_ETAG_HEX"' http://127.0.0.1:8000/api/scripture/current.png
```

A matching `If-None-Match` returns **304** with an empty body and the same ETag. A mismatch returns **200** and the image. Weak validators (`W/"..."`) do not match. `Content-Type` is omitted on the 304 because that response has no body.

If nothing is eligible and no fallback is configured, the response is **404** `text/plain`.

### `GET /api/scripture/current`

```json
{
  "date": "2026-12-15",
  "filename": "2026-12-15.png",
  "image_url": "http://127.0.0.1:8000/api/scripture/current.png",
  "next_rotation": "2026-12-29",
  "refresh_interval": 86400,
  "checksum": "sha256:64-character-sha256-hex"
}
```

- `date` is the filename date, or `null` for a fallback file whose name is not a date.
- `next_rotation` is the next future filename date, or `null` when there isn't one.
- `refresh_interval` is advisory seconds (`DISPLAY_REFRESH_INTERVAL`). The Kindle must keep its own schedule.
- `checksum` is `sha256:` plus the same digest as the ETag, without quotes.
- `image_url` is built from `APP_URL`.

When no image and no fallback exist, the response is **404** JSON: `{"message":"No scripture image is available."}`.

## Browser preview

`GET /` is public. It shows the current processed image, the active date, and the filename. Server-rendered HTML only.

`GET /preview/2026-12-29` shows that date's processed image, including dates that are not active yet. `GET /preview/2026-12-29.png` returns the PNG. A date with no file is **404**. The date must be `YYYY-MM-DD`; anything else, including `..` and encoded traversal, is **404** and is never used as a filesystem path.

Set `PREVIEW_TOKEN` to require `?token=` or the `X-Preview-Token` header on both preview routes. `GET /` and `GET /api/scripture/current.png` stay public. When `PREVIEW_TOKEN` is empty, future previews are open. Leave it empty only on a machine that is not reachable by anyone who should not see unpublished artwork.

When a token is set, the preview HTML embeds it in the image URL so the picture can load without JavaScript.

## Image processing

Output is always PNG. Originals are not modified.

| Setting | Effect |
| --- | --- |
| `DISPLAY_WIDTH` and `DISPLAY_HEIGHT` | Both must be set before the image is resized. The whole image is scaled to fit inside that canvas and centered. It is never cropped. Empty width or height means no resize and no padding canvas. |
| `DISPLAY_GRAYSCALE` | Convert to grayscale. Default `true`. |
| `DISPLAY_DITHER` | Floyd–Steinberg dither to black and white after grayscale. Default `false`. Turning dither on implies grayscale. |
| `DISPLAY_BACKGROUND` | Padding and transparency flatten color. `white`, `black`, `gray`/`grey`, or `#RRGGBB` / `#RGB`. Default `white`. |

EXIF orientation is applied for JPEG (and any other file GD's EXIF reader understands) before scaling, so phone photos are not served on their side.

Processed files are cached in `storage/app/scripture-cache/`. The cache key is a hash of the source file bytes plus width, height, grayscale, dither, and background. Replacing the artwork or changing those settings produces a new file. Deleting the cache directory is safe; the next request rebuilds it. Identical bytes keep the existing cache entry even if the file's modification time changes.

Do not hardcode a Kindle resolution here. Set width and height when the target panel is known.

## Configuration

`config/scripture.php` is the only place these are read. Do not call `env()` elsewhere.

| Variable | Default | Meaning |
| --- | --- | --- |
| `APP_TIMEZONE` | `UTC` in a stock Laravel config; this project ships `America/Chicago` | "Today" for choosing the image. A moment that is still the previous evening in Chicago must not roll the artwork early. |
| `APP_URL` | `http://localhost:8000` | Used for `image_url` in the metadata JSON. |
| `SCRIPTURE_IMAGE_PATH` | `scripture` | Directory relative to `storage/app/`, or an absolute path. |
| `SCRIPTURE_FALLBACK_IMAGE` | empty | Filename inside that directory, or an absolute path. Empty means 404 when no dated image is eligible. A relative value may not contain a directory. |
| `DISPLAY_WIDTH` | empty | Target width in pixels. Ignored unless height is set too. |
| `DISPLAY_HEIGHT` | empty | Target height in pixels. |
| `DISPLAY_GRAYSCALE` | `true` | Grayscale output. |
| `DISPLAY_DITHER` | `false` | Black-and-white dither. |
| `DISPLAY_BACKGROUND` | `white` | Pad and flatten color. |
| `DISPLAY_REFRESH_INTERVAL` | `86400` | Advisory refresh seconds in the metadata JSON. |
| `PREVIEW_TOKEN` | empty | When non-empty, gates `/preview/{date}` and `/preview/{date}.png` only. |

`SESSION_DRIVER`, `CACHE_STORE`, and `QUEUE_CONNECTION` in `.env.example` are set so the framework does not need a database. This app does not use sessions, the Laravel cache, or queues for scripture serving.

## Kindle cycle

Configure the device separately. The intended loop is:

1. Wake from low-power sleep.
2. Enable Wi-Fi.
3. Request `GET /api/scripture/current.png`.
4. Compare the ETag or the `sha256:` checksum with the image already stored on the device.
5. Update the e-ink panel only when the image changed. A **304** means keep the current panel.
6. Disable Wi-Fi.
7. Sleep.

Check in about once a day (`86400` seconds) even though the artwork usually changes less often. If the server cannot be reached, keep the image already on the panel and try again at the next wake. This application does not implement that client.

`curl` and `wget` can request the image URL directly. They do not need a cookie jar.

## Tests

```bash
php artisan test
```

Tests use a temporary scripture directory and Carbon's test clock. They do not read the wall clock or the real `storage/app/scripture` folder.

## Deployment

Point the web server document root at `public/`. Set `APP_URL` to the public origin and `APP_TIMEZONE` to the zone that should decide the active date. Provide a persistent `storage/` directory the PHP user can write (`storage/app/scripture-cache`, `storage/framework`, `storage/logs`).

No migration, no scheduler, and no queue worker are required. After the code is deployed, add or replace image files in the scripture directory whenever a new piece of artwork is ready.

This repository does not currently have a remote or a deploy workflow. Ship code by committing it and pushing to whatever remote you attach. Do not copy the application tree onto a host by hand as a substitute for that.
