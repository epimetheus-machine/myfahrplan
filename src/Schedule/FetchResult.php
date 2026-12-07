<?php

namespace App\Schedule;

final readonly class FetchResult
{
    /**
     * @param string|null $content null if the server answered "304 Not Modified"
     */
    public function __construct(
        public ?string $content,
        public ?string $etag = null,
        public ?string $lastModified = null,
    ) {
    }

    public function isNotModified(): bool
    {
        return null === $this->content;
    }
}
