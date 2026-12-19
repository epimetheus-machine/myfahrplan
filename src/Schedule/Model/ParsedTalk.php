<?php

namespace App\Schedule\Model;

use Symfony\Component\Uid\Uuid;

final readonly class ParsedTalk
{
    /**
     * @param list<ParsedPerson> $persons
     */
    public function __construct(
        public Uuid $guid,
        public string $title,
        public \DateTimeImmutable $start,
        public int $durationMinutes,
        public ?string $room = null,
        /** Where a talk without a room takes place, as free text (schedule.v2.json). */
        public ?string $location = null,
        public ?string $sourceId = null,
        public ?string $slug = null,
        public ?string $subtitle = null,
        public ?string $abstract = null,
        public ?string $description = null,
        public ?string $track = null,
        public ?string $type = null,
        public ?string $language = null,
        public ?string $url = null,
        /** True if the schedule says the talk will not be recorded, false if it will be, null if it does not say. */
        public ?bool $doNotRecord = null,
        public array $persons = [],
        /** The conference day the schedule lists the talk under; may differ from the start date after midnight. */
        public ?\DateTimeImmutable $day = null,
        /** pretalx's short code of the talk, as other tools (e.g. halfnarp) refer to it. */
        public ?string $code = null,
    ) {
    }
}
