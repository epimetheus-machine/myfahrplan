<?php

namespace App\Schedule\View;

final readonly class TimelineDay
{
    /**
     * Rooms with talks this day: the name is null for talks without a room;
     * the position is among all of the schedule's rooms, the same on all days.
     *
     * @param list<array{name: string|null, column: int, span: int, position: int}> $rooms
     * @param list<\DateTimeImmutable>                                              $hours the full hours shown, the first one at slot 0
     * @param list<TimelineItem>                                                    $items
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
