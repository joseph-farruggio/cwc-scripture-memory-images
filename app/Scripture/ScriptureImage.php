<?php

namespace App\Scripture;

readonly class ScriptureImage
{
    public function __construct(
        public string $path,
        public string $filename,
        public ?string $date,
    ) {}
}
