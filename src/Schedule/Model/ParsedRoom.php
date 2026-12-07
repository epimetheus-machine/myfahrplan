<?php

namespace App\Schedule\Model;

final readonly class ParsedRoom
{
    public function __construct(
        public string $name,
        public ?string $guid = null,
    ) {
    }
}
