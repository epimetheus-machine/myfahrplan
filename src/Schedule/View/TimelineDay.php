<?php

namespace App\Schedule\View;

final readonly class TimelineDay
{
    /**
     * @param list<array{name: string|null, column: int, span: int}> $rooms rooms with talks this day; name null for talks without a room
     * @param list<\DateTimeImmutable>                               $hours the full hours shown, the first one at slot 0
     * @param list<TimelineItem>                                     $items
     */
    public function __construct(
        public \DateTimeImmutable $date,
        public array $rooms,
        public int $columnCount,
        public int $slotCount,
        public array $hours,
        public array $items,
    ) {
    }
}
