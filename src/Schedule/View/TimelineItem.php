<?php

namespace App\Schedule\View;

/**
 * A talk placed on the timeline grid. Slots are 5-minute rows counted from
 * the start of the day's first hour; columns are grid lines.
 */
final readonly class TimelineItem
{
    public function __construct(
        public ScheduleRow $row,
        public int $slotStart,
        public int $slotEnd,
        public int $column,
        public int $span,
    ) {
    }
}
