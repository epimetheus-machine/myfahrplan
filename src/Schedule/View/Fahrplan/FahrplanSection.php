<?php

namespace App\Schedule\View\Fahrplan;

/**
 * Talks under a black bar: a day, or a few hours of one.
 */
final readonly class FahrplanSection
{
    /**
     * @param non-empty-list<FahrplanRow> $rows
     */
    public function __construct(
        public string $label,
        public array $rows,
    ) {
    }
}
