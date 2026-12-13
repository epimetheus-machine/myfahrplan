<?php

namespace App\Schedule\Model;

use App\Schedule\ScheduleFormat;

/**
 * A schedule as read from a schedule.xml or schedule.json, independent of the format.
 */
final readonly class ParsedSchedule
{
    /**
     * @param list<ParsedRoom> $rooms
     * @param list<ParsedTalk> $talks
     * @param list<string>     $warnings problems that did not stop the import, e.g. skipped talks
     */
    public function __construct(
        public ScheduleFormat $format,
        public ?string $title,
        public ?string $acronym,
        public ?string $version,
        public ?string $timeZone,
        public ?\DateTimeImmutable $startDate,
        public ?\DateTimeImmutable $endDate,
        public array $rooms,
        public array $talks,
        public array $warnings = [],
    ) {
    }
}
