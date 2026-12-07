<?php

namespace App\Schedule\Parser;

use App\Schedule\InvalidScheduleException;
use App\Schedule\Model\ParsedSchedule;

/**
 * Reads a schedule.xml or schedule.json; the format is detected from the content.
 */
final class ScheduleParser
{
    public function __construct(
        private readonly XmlScheduleParser $xmlParser,
        private readonly JsonScheduleParser $jsonParser,
    ) {
    }

    /**
     * @throws InvalidScheduleException
     */
    public function parse(string $content): ParsedSchedule
    {
        // Ignore a UTF-8 byte order mark and leading white space.
        $content = ltrim(str_starts_with($content, "\u{FEFF}") ? substr($content, 3) : $content);

        return match ($content[0] ?? '') {
            '<' => $this->xmlParser->parse($content),
            '{' => $this->jsonParser->parse($content),
            default => throw new InvalidScheduleException('The file is neither a schedule.xml nor a schedule.json.'),
        };
    }
}
