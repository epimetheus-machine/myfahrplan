<?php

namespace App\Schedule\Parser;

use App\Schedule\InvalidScheduleException;
use App\Schedule\Model\ParsedRoom;
use App\Schedule\Model\ParsedSchedule;
use App\Schedule\ScheduleFormat;

/**
 * Reads the c3voc schedule.v2.json (see https://github.com/voc/schedule/pull/146),
 * as the 39C3 hub exports it.
 *
 * Unlike version 1, the events are one flat list, each with a start and end
 * date-time, a room reference by guid (or none, for talks not placed yet)
 * and, in place of a room, maybe a free-text location. The schema is still
 * in beta, so this reads leniently: texts may be strings or objects by
 * language, and version 1 field names are accepted where they differ.
 */
final class JsonV2ScheduleParser
{
    /** Event states that are not, or no longer, part of the schedule. */
    private const array SKIPPED_STATES = ['DRAFT', 'SUBMITTED', 'REJECTED', 'CANCELED', 'CANCELLED', 'WITHDRAWN', 'DELETED'];

    /** Event types of breaks and other entries that are not talks. */
    private const array SKIPPED_TYPES = ['BREAK', 'META'];

    /** Room recording features that mean talks there are not recorded, unless the room says otherwise. */
    private const array NOT_RECORDED = ['NOT_RECORDED_BY_DEFAULT', 'RECORDING_FORBIDDEN', 'RECORDING_NOT_POSSIBLE'];

    /**
     * Whether decoded JSON is a schedule.v2.json: it has a flat list of events
     * instead of events by day and room, or says so in its schema.
     *
     * @param array<mixed> $data
     */
    public static function supports(array $data): bool
    {
        $schema = $data['$schema'] ?? null;
        if (\is_string($schema) && str_contains($schema, 'schema2')) {
            return true;
        }

        $schedule = $data['schedule'] ?? null;

        return \is_array($schedule) && isset($schedule['events']) && \is_array($schedule['events']);
    }

    public function parse(string $content): ParsedSchedule
    {
        return $this->parseData(JsonScheduleParser::decode($content));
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
        $timeZoneName = Values::timeZone(Values::text(self::map($conference['timeZone'] ?? null)['name'] ?? $conference['time_zone_name'] ?? null));
        $timeZone = new \DateTimeZone($timeZoneName ?? 'UTC');

        // Rooms in the schedule's order, by guid for the events' references.
        $rooms = [];
        $roomsByGuid = [];
        $notRecorded = [];
        foreach (self::list($conference['rooms'] ?? null) as $room) {
            $room = self::map($room);
            $name = Values::text($room['name'] ?? null, 255);
            if (null === $name || isset($rooms[$name])) {
                continue;
            }
            $guid = Values::uuid(Values::text($room['guid'] ?? null))?->toRfc4122();
            $rooms[$name] = new ParsedRoom($name, $guid);
            if (null !== $guid) {
                $roomsByGuid[$guid] = $name;
            }
            $recording = Values::text(self::map($room['features'] ?? null)['recording'] ?? null);
            if (null !== $recording) {
                $notRecorded[$name] = \in_array($recording, self::NOT_RECORDED, true);
            }
        }

        $tracks = [];
        foreach (self::list($conference['tracks'] ?? null) as $track) {
            $track = self::map($track);
            $name = Values::text($track['name'] ?? null, 255);
            $slug = Values::text($track['slug'] ?? null);
            if (null !== $name && null !== $slug) {
                $tracks[$slug] = $name;
            }
        }

        // The conference days, to give each talk the day it is listed under.
        $days = [];
        foreach (self::list($conference['days'] ?? null) as $day) {
            $day = self::map($day);
            $date = Values::date(Values::text($day['date'] ?? null))?->format('Y-m-d');
            if (null !== $date) {
                $days[] = [
                    'date' => $date,
                    'start' => Values::dateTime(Values::text($day['start'] ?? $day['day_start'] ?? null), $timeZone),
                    'end' => Values::dateTime(Values::text($day['end'] ?? $day['day_end'] ?? null), $timeZone),
                ];
            }
        }

        $talks = [];
        $warnings = [];
        foreach (self::list($schedule['events'] ?? null) as $event) {
            $event = self::map($event);
            $state = Values::text($event['state'] ?? null);
            $type = Values::text($event['type'] ?? null);
            if ((null !== $state && \in_array(strtoupper($state), self::SKIPPED_STATES, true)) || (null !== $type && \in_array(strtoupper($type), self::SKIPPED_TYPES, true))) {
                continue;
            }

            $languages = self::languages($event);
            $room = self::roomName($event['room'] ?? null, $roomsByGuid);
            $persons = [];
            foreach (self::list($event['participants'] ?? $event['persons'] ?? null) as $person) {
                $person = self::map($person);
                $persons[] = [
                    'name' => Values::text($person['name'] ?? $person['public_name'] ?? null, 255),
                    'guid' => Values::text($person['guid'] ?? null),
                    'id' => Values::text($person['id'] ?? $person['code'] ?? null, 50),
                ];
            }

            $fields = [
                'guid' => $event['guid'] ?? null,
                'id' => $event['id'] ?? null,
                'code' => $event['code'] ?? null,
                'title' => self::localized($event['title'] ?? null, $languages),
                'subtitle' => self::localized($event['subtitle'] ?? null, $languages),
                'abstract' => self::localized($event['abstract'] ?? null, $languages),
                'description' => self::localized($event['description'] ?? null, $languages),
                'date' => $event['start'] ?? $event['date'] ?? null,
                'end' => $event['end'] ?? null,
                'duration' => $event['duration'] ?? null,
                'room' => $room,
                'location' => self::location($event['location'] ?? null),
                'slug' => $event['slug'] ?? null,
                'url' => $event['url'] ?? null,
                'track' => self::trackName($event['track'] ?? null, $tracks),
                'type' => null !== $type ? mb_strtolower($type) : null,
                'language' => $languages[0] ?? null,
                'do_not_record' => $event['do_not_record'] ?? (null !== $room ? ($notRecorded[$room] ?? null) : null),
            ];

            try {
                $start = Values::dateTime(Values::text($fields['date']), $timeZone);
                $talk = TalkBuilder::build($fields, $persons, null, null !== $start ? self::dayOf($start, $days, $timeZone) : null, $acronym, $timeZone);
            } catch (InvalidScheduleException $e) {
                $warnings[] = $e->getMessage();
                continue;
            }

            if (null !== $talk->room && !isset($rooms[$talk->room])) {
                $rooms[$talk->room] = new ParsedRoom($talk->room);
            }
            $talks[] = $talk;
        }

        return new ParsedSchedule(
            format: ScheduleFormat::JsonV2,
            title: $title,
            acronym: $acronym,
            version: Values::text($schedule['version'] ?? null, 255),
            timeZone: $timeZoneName,
            startDate: self::localDate(Values::text($conference['start'] ?? null), $timeZone),
            endDate: self::localDate(Values::text($conference['end'] ?? null), $timeZone),
            rooms: array_values($rooms),
            talks: $talks,
            warnings: $warnings,
        );
    }

    /**
     * The event's languages, lowercase: "languages" in version 2, "language" before.
     *
     * @param array<string, mixed> $event
     *
     * @return list<string>
     */
    private static function languages(array $event): array
    {
        $languages = [];
        foreach (\is_array($event['languages'] ?? null) ? $event['languages'] : [$event['language'] ?? null] as $language) {
            $language = Values::text($language, 20);
            if (null !== $language) {
                $languages[] = mb_strtolower($language);
            }
        }

        return array_values(array_unique($languages));
    }

    /**
     * A text that may be given in several languages, as {"en": "…", "de": "…"}:
     * the one in the talk's language, else English, else the first.
     *
     * @param list<string> $languages
     */
    private static function localized(mixed $value, array $languages): mixed
    {
        if (!\is_array($value) || array_is_list($value)) {
            return $value;
        }

        foreach ([...$languages, 'en'] as $language) {
            if (null !== Values::text($value[$language] ?? null)) {
                return $value[$language];
            }
        }
        foreach ($value as $text) {
            if (null !== Values::text($text)) {
                return $text;
            }
        }

        return null;
    }

    /**
     * The room's name: a reference by guid to the conference's rooms, or a name.
     *
     * @param array<string, string> $roomsByGuid
     */
    private static function roomName(mixed $room, array $roomsByGuid): ?string
    {
        if (!\is_array($room)) {
            return Values::text($room, 255);
        }

        $guid = Values::uuid(Values::text($room['guid'] ?? null))?->toRfc4122();

        return (null !== $guid ? ($roomsByGuid[$guid] ?? null) : null) ?? Values::text($room['name'] ?? null, 255);
    }

    /**
     * Where a talk without a room takes place, as the organizers wrote it;
     * placeholders such as "TBA" or "tbd" say nothing.
     */
    private static function location(mixed $location): ?string
    {
        $name = Values::text(\is_array($location) ? ($location['name'] ?? null) : $location, 255);

        return null === $name || 1 === preg_match('/^t\.?\s*b\.?\s*[ad]\.?$/i', $name) ? null : $name;
    }

    /**
     * The track's name: a reference by slug to the conference's tracks, or a name.
     *
     * @param array<string, string> $tracks
     */
    private static function trackName(mixed $track, array $tracks): ?string
    {
        if (!\is_array($track)) {
            return Values::text($track, 255);
        }

        $slug = Values::text($track['slug'] ?? null);

        return Values::text($track['name'] ?? null, 255) ?? (null !== $slug ? ($tracks[$slug] ?? $slug) : null);
    }

    /**
     * The conference day a talk starting then is listed under: the day whose
     * hours include it, else its date in the conference's time zone.
     *
     * @param list<array{date: string, start: ?\DateTimeImmutable, end: ?\DateTimeImmutable}> $days
     */
    private static function dayOf(\DateTimeImmutable $start, array $days, \DateTimeZone $timeZone): string
    {
        foreach ($days as $day) {
            if (null !== $day['start'] && null !== $day['end'] && $start >= $day['start'] && $start < $day['end']) {
                return $day['date'];
            }
        }

        return $start->setTimezone($timeZone)->format('Y-m-d');
    }

    private static function localDate(?string $value, \DateTimeZone $timeZone): ?\DateTimeImmutable
    {
        if (null === $value || 1 !== preg_match('/T\d/', $value)) {
            return Values::date($value);
        }

        return Values::date(Values::dateTime($value, $timeZone)?->setTimezone($timeZone)->format('Y-m-d'));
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
