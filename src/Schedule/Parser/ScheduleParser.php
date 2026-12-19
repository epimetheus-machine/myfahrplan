<?php

namespace App\Schedule\Parser;

use App\Schedule\InvalidScheduleException;
use App\Schedule\Model\ParsedSchedule;

/**
 * Reads a schedule.xml, schedule.json, schedule.v2.json or iCalendar file; the
 * format is detected from the content.
 */
final class ScheduleParser
{
    public function __construct(
        private readonly XmlScheduleParser $xmlParser,
        private readonly JsonScheduleParser $jsonParser,
        private readonly IcsScheduleParser $icsParser,
        private readonly JsonV2ScheduleParser $jsonV2Parser = new JsonV2ScheduleParser(),
    ) {
    }

    /**
     * @throws InvalidScheduleException
     */
    public function parse(string $content): ParsedSchedule
    {
        // Ignore a UTF-8 byte order mark and leading white space.
        $content = ltrim(str_starts_with($content, "\u{FEFF}") ? substr($content, 3) : $content);

        return match (true) {
            str_starts_with($content, '<') => $this->xmlParser->parse($content),
            str_starts_with($content, '{') => $this->parseJson($content),
            0 === strncasecmp($content, 'BEGIN:VCALENDAR', 15) => $this->icsParser->parse($content),
            default => throw new InvalidScheduleException('The file is neither a schedule.xml, a schedule.json nor an iCalendar file.'),
        };
    }

    private function parseJson(string $content): ParsedSchedule
    {
        $data = JsonScheduleParser::decode($content);

        return JsonV2ScheduleParser::supports($data) ? $this->jsonV2Parser->parseData($data) : $this->jsonParser->parseData($data);
    }
}
