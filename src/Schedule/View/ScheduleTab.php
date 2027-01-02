<?php

namespace App\Schedule\View;

/**
 * A tab above the schedule, or a choice of the switch for whose talks are shown.
 */
final readonly class ScheduleTab
{
    /**
     * @param string                $id    one of the constants of ScheduleFilter
     * @param array<string, string> $query the filter behind the tab, as query parameters
     */
    public function __construct(
        public string $id,
        public array $query,
        public bool $active,
    ) {
    }
}
