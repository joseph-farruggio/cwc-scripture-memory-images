<?php

namespace App\Http\Controllers;

use App\Http\Responses\ScripturePngResponse;
use App\Scripture\ImageProcessor;
use App\Scripture\ScriptureSelector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class ScriptureController extends Controller
{
    public function __construct(
        private ScriptureSelector $selector,
        private ImageProcessor $processor,
        private ScripturePngResponse $png,
    ) {}

    public function image(Request $request): Response
    {
        $selection = $this->selector->select();

        if ($selection->image === null) {
            return $this->missing();
        }

        try {
            $bytes = $this->processor->process($selection->image->path);
        } catch (RuntimeException $exception) {
            report($exception);

            return $this->failed();
        }

        return $this->png->make($request, $bytes);
    }

    public function metadata(): JsonResponse
    {
        $selection = $this->selector->select();

        if ($selection->image === null) {
            return response()->json([
                'message' => 'No scripture image is available.',
            ], 404, [
                'Cache-Control' => 'no-cache',
            ]);
        }

        try {
            $bytes = $this->processor->process($selection->image->path);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json([
                'message' => 'Scripture image could not be processed.',
            ], 500, [
                'Cache-Control' => 'no-cache',
            ]);
        }

        return ScripturePngResponse::noCache(response()->json([
            'date' => $selection->image->date,
            'filename' => $selection->image->filename,
            'image_url' => url('/api/scripture/current.png'),
            'next_rotation' => $selection->nextRotation,
            'refresh_interval' => (int) config('scripture.refresh_interval'),
            'checksum' => ScripturePngResponse::checksum($bytes),
        ], 200, [
            'Cache-Control' => 'no-cache',
        ]));
    }

    private function missing(): Response
    {
        return response('No scripture image is available.', 404, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    }

    private function failed(): Response
    {
        return response('Scripture image could not be processed.', 500, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
