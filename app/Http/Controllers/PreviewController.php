<?php

namespace App\Http\Controllers;

use App\Http\Responses\ScripturePngResponse;
use App\Scripture\ImageProcessor;
use App\Scripture\ScriptureCatalog;
use App\Scripture\ScriptureImage;
use App\Scripture\ScriptureSelector;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class PreviewController extends Controller
{
    public function __construct(
        private ScriptureSelector $selector,
        private ScriptureCatalog $catalog,
        private ImageProcessor $processor,
        private ScripturePngResponse $png,
    ) {}

    public function current(): Response
    {
        $selection = $this->selector->select();

        if ($selection->image === null) {
            return $this->unavailable('No scripture image is available.');
        }

        return $this->page(
            heading: 'Current scripture',
            image: $selection->image,
            imageUrl: '/api/scripture/current.png',
        );
    }

    public function show(string $date): Response
    {
        $image = $this->resolve($date);

        if ($image === null) {
            return $this->unavailable('No scripture image is available.');
        }

        return $this->page(
            heading: 'Preview',
            image: $image,
            imageUrl: $this->previewImageUrl($date),
        );
    }

    public function image(Request $request, string $date): Response
    {
        $image = $this->resolve($date);

        if ($image === null) {
            return response('No scripture image is available.', 404, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-cache',
            ]);
        }

        try {
            $bytes = $this->processor->process($image->path);
        } catch (RuntimeException $exception) {
            report($exception);

            return response('Scripture image could not be processed.', 500, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-cache',
            ]);
        }

        return $this->png->make($request, $bytes);
    }

    private function resolve(string $date): ?ScriptureImage
    {
        if (! ScriptureCatalog::isValidDate($date) || $this->pathLooksUnsafe($date)) {
            return null;
        }

        return $this->catalog->imageForDate($date);
    }

    private function page(string $heading, ScriptureImage $image, string $imageUrl): Response
    {
        return response()
            ->view('scripture.show', [
                'heading' => $heading,
                'date' => $image->date,
                'filename' => $image->filename,
                'imageUrl' => $imageUrl,
            ])
            ->header('Cache-Control', 'no-cache');
    }

    private function previewImageUrl(string $date): string
    {
        $url = '/preview/'.$date.'.png';
        $token = (string) config('scripture.preview_token');

        if ($token === '') {
            return $url;
        }

        return $url.'?token='.rawurlencode($token);
    }

    private function unavailable(string $message): Response
    {
        return response()
            ->view('scripture.unavailable', ['message' => $message], 404)
            ->header('Cache-Control', 'no-cache');
    }

    private function pathLooksUnsafe(string $value): bool
    {
        return str_contains($value, '..')
            || str_contains($value, '/')
            || str_contains($value, '\\')
            || str_contains($value, "\0");
    }
}
