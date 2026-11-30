<?php

namespace App\Scripture;

readonly class ScriptureSelection
{
    public function __construct(
        public ?ScriptureImage $image,
        public ?string $nextRotation,
    ) {}
}
