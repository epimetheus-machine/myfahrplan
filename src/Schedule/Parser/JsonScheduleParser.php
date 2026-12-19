<?php

namespace App\Schedule\Parser;

use App\Schedule\InvalidScheduleException;
use App\Schedule\Model\ParsedRoom;
use App\Schedule\Model\ParsedSchedule;
use App\Schedule\ScheduleFormat;

/**
 * Reads the c3voc schedule.json (see https://c3voc.de/schedule/schema.json).
 */
final class JsonScheduleParser
{
    public function parse(string $content): ParsedSchedule
    {
        return $this->parseData(self::decode($content));
    }

    /**
     * @return array<mixed>
     *
     * @throws InvalidScheduleException
     */
    public static function decode(string $content): array
    {
        try {
            $data = json_decode($content, true, 64, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidScheduleException(\sprintf('The JSON file could not be read: %s', $e->getMessage()), previous: $e);
        }

        return \is_array($data) ? $data : [];
    }

    /**
     * @param array<mixed> $data
     */
    public function parseData(array $data): ParsedSchedule
    {
        $schedule = self::map($data['schedule'] ?? null);
        $conference = self::map($schedule['conference'] ?? null);
        if ([] === $conference) {
            throw new InvalidScheduleException('The JSON file is not a schedule: it has no "schedule.conference" object.');
        }

        $title = Values::text($conference['title'] ?? null, 255);
        if (null === $title) {
            throw new InvalidScheduleException('The schedule has no conference title.');
        }

        $acronym = Values::text($conference['acronym'] ?? null, 100);
        $timeZoneName = Values::timeZone(Values::text($conference['time_zone_name'] ?? null));
        $timeZone = new \DateTimeZone($timeZoneName ?? 'UTC');

        $rooms = [];
        foreach (self::list($conference['rooms'] ?? null) as $room) {
            $room = self::map($room);
            $name = Values::text($room['name'] ?? null, 255);
            if (null !== $name && !isset($rooms[$name])) {
                $rooms[$name] = new ParsedRoom($name, Values::uuid(Values::text($room['guid'] ?? null))?->toRfc4122());
            }
        }

        $talks = [];
        $warnings = [];
        foreach (self::list($conference['days'] ?? null) as $day) {
            $day = self::map($day);
            $dayDate = Values::date(Values::text($day['date'] ?? null))?->format('Y-m-d');
            foreach (self::map($day['rooms'] ?? null) as $roomName => $events) {
                $roomName = Values::text($roomName, 255);
                foreach (self::list($events) as $event) {
                    $event = self::map($event);
                    $persons = [];
                    foreach (self::list($event['persons'] ?? null) as $person) {
                        $person = self::map($person);
                        $persons[] = [
                            'name' => Values::text($person['name'] ?? $person['public_name'] ?? null, 255),
                            'guid' => Values::text($person['guid'] ?? null),
                            'id' => Values::text($person['id'] ?? $person['code'] ?? null, 50),
                        ];
                    }

                    try {
                        $talk = TalkBuilder::build($event, $persons, $roomName, $dayDate, $acronym, $timeZone);
                    } catch (InvalidScheduleException $e) {
                        $warnings[] = $e->getMessage();
                        continue;
                    }

                    if (null !== $talk->room && !isset($rooms[$talk->room])) {
                        $rooms[$talk->room] = new ParsedRoom($talk->room);
                    }
                    $talks[] = $talk;
                }
            }
        }

        return new ParsedSchedule(
            format: ScheduleFormat::Json,
            title: $title,
            acronym: $acronym,
            version: Values::text($schedule['version'] ?? null, 255),
            timeZone: $timeZoneName,
            startDate: Values::date(Values::text($conference['start'] ?? null)),
            endDate: Values::date(Values::text($conference['end'] ?? null)),
            rooms: array_values($rooms),
            talks: $talks,
            warnings: $warnings,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function map(mixed $value): array
    {
        if (!\is_array($value)) {
            return [];
        }

        $map = [];
        foreach ($value as $key => $item) {
            $map[(string) $key] = $item;
        }

        return $map;
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $value): array
    {
        return \is_array($value) && array_is_list($value) ? $value : [];
    }
}
