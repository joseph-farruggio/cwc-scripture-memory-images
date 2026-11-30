<?php

namespace App\Scripture;

use DateTimeImmutable;

class ScriptureCatalog
{
    /**
     * Rank is lowest-wins. PNG is the primary format when one date has
     * more than one file.
     *
     * @var array<string, int>
     */
    private const EXTENSIONS = [
        'png' => 0,
        'webp' => 1,
        'jpg' => 2,
        'jpeg' => 3,
    ];

    public static function isValidDate(string $value): bool
    {
        if (! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value)) {
            return false;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        $warnings = is_array($errors) ? ($errors['warning_count'] ?? 0) : 0;
        $errorCount = is_array($errors) ? ($errors['error_count'] ?? 0) : 0;

        return $parsed instanceof DateTimeImmutable
            && $warnings === 0
            && $errorCount === 0
            && $parsed->format('Y-m-d') === $value;
    }

    public function directory(): string
    {
        $path = (string) config('scripture.path');

        if ($this->isAbsolutePath($path)) {
            return $path;
        }

        return storage_path('app/'.ltrim($path, '/'));
    }

    /**
     * Dated artwork in the scripture directory, oldest first.
     * Invalid names, nested files, and links that resolve outside the
     * directory are ignored.
     *
     * @return list<ScriptureImage>
     */
    public function datedImages(): array
    {
        $root = realpath($this->directory());

        if ($root === false || ! is_dir($root)) {
            return [];
        }

        $entries = scandir($root);

        if ($entries === false) {
            return [];
        }

        $prefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $best = [];

        foreach ($entries as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $parsed = $this->parseFilename($name);

            if ($parsed === null) {
                continue;
            }

            $full = $prefix.$name;

            if (! is_file($full)) {
                continue;
            }

            $real = realpath($full);

            if ($real === false || ! str_starts_with($real, $prefix)) {
                continue;
            }

            [$date, $extension] = $parsed;
            $rank = self::EXTENSIONS[$extension];

            if (! isset($best[$date]) || $rank < $best[$date]['rank']) {
                $best[$date] = [
                    'rank' => $rank,
                    'image' => new ScriptureImage($real, $name, $date),
                ];
            }
        }

        uasort($best, fn (array $a, array $b): int => $a['image']->date <=> $b['image']->date);

        return array_values(array_map(
            fn (array $entry): ScriptureImage => $entry['image'],
            $best,
        ));
    }

    public function imageForDate(string $date): ?ScriptureImage
    {
        if (! self::isValidDate($date)) {
            return null;
        }

        foreach ($this->datedImages() as $image) {
            if ($image->date === $date) {
                return $image;
            }
        }

        return null;
    }

    public function fallback(): ?ScriptureImage
    {
        $fallback = (string) config('scripture.fallback');

        if ($fallback === '') {
            return null;
        }

        if ($this->isAbsolutePath($fallback)) {
            $real = realpath($fallback);

            if ($real === false || ! is_file($real)) {
                return null;
            }

            return new ScriptureImage($real, basename($real), $this->dateFromFilename(basename($real)));
        }

        if (basename($fallback) !== $fallback || str_contains($fallback, '..')) {
            return null;
        }

        $root = realpath($this->directory());

        if ($root === false) {
            return null;
        }

        $candidate = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$fallback;
        $real = realpath($candidate);
        $prefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        if ($real === false || ! is_file($real) || ! str_starts_with($real, $prefix)) {
            return null;
        }

        return new ScriptureImage($real, basename($real), $this->dateFromFilename(basename($real)));
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function parseFilename(string $filename): ?array
    {
        if (! preg_match('/\A(\d{4}-\d{2}-\d{2})\.(png|jpe?g|webp)\z/i', $filename, $matches)) {
            return null;
        }

        $date = $matches[1];

        if (! self::isValidDate($date)) {
            return null;
        }

        return [$date, strtolower($matches[2])];
    }

    private function dateFromFilename(string $filename): ?string
    {
        $parsed = $this->parseFilename($filename);

        return $parsed[0] ?? null;
    }

    private function isAbsolutePath(string $path): bool
    {
        if (str_starts_with($path, '/') || str_starts_with($path, '\\')) {
            return true;
        }

        return strlen($path) > 2
            && ctype_alpha($path[0])
            && $path[1] === ':'
            && ($path[2] === '/' || $path[2] === '\\');
    }
}
