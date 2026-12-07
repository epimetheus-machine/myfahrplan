<?php

namespace App\Schedule\View;

final readonly class ScheduleDay
{
    /**
     * @param list<ScheduleRow> $rows
     */
    public function __construct(
        public \DateTimeImmutable $date,
        public array $rows,
    ) {
    }
}
