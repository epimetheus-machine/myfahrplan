<?php

namespace App\Schedule\View;

/**
 * A tab above the schedule.
 */
final readonly class ScheduleTab
{
    /**
     * @param string                $id    a day (Y-m-d), or one of the TAB_ constants of ScheduleFilter
     * @param array<string, string> $query the filter behind the tab, as query parameters
     */
    public function __construct(
        public string $id,
        public array $query,
        public bool $active,
        /** For the tab of a day. */
        public ?\DateTimeImmutable $day = null,
    ) {
    }
}
