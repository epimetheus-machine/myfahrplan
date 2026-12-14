<?php

namespace App\Schedule\Parser;

use App\Schedule\InvalidScheduleException;
use App\Schedule\Model\ParsedRoom;
use App\Schedule\Model\ParsedSchedule;
use App\Schedule\ScheduleFormat;

/**
 * Reads frab's schedule.xml (see https://github.com/voc/schedule, validator/xsd),
 * which pretalx and Pentabarf (e.g. FOSDEM) export too. Pentabarf adds
 * top-level <tracks> and <persons>, which are not needed and ignored.
 */
final class XmlScheduleParser
{
    private const array TALK_FIELDS = ['title', 'subtitle', 'room', 'date', 'start', 'duration', 'abstract', 'description', 'slug', 'track', 'type', 'language', 'url'];

    public function parse(string $content): ParsedSchedule
    {
        $previous = libxml_use_internal_errors(true);
        try {
            // No LIBXML_NOENT: entities are not expanded, and LIBXML_NONET
            // forbids loading anything from the network.
            $xml = simplexml_load_string($content, \SimpleXMLElement::class, \LIBXML_NONET | \LIBXML_NOCDATA | \LIBXML_COMPACT);
            if (false === $xml) {
                $error = libxml_get_last_error();
                throw new InvalidScheduleException(\sprintf('The XML file could not be read: %s', false !== $error ? trim($error->message).' (line '.$error->line.')' : 'unknown error'));
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ('schedule' !== $xml->getName()) {
            throw new InvalidScheduleException(\sprintf('The XML file is not a schedule: its root element is <%s> instead of <schedule>.', $xml->getName()));
        }

        $conference = $xml->conference;
        $title = Values::text($conference->title ?? null, 255);
        if (null === $title) {
            throw new InvalidScheduleException('The schedule has no conference title.');
        }

        $acronym = Values::text($conference->acronym ?? null, 100);
        $timeZoneName = Values::timeZone(Values::text($conference->time_zone_name ?? null));
        $timeZone = new \DateTimeZone($timeZoneName ?? 'UTC');

        $rooms = [];
        $talks = [];
        $warnings = [];
        foreach ($xml->day as $day) {
            $dayDate = Values::date(Values::text($day['date']))?->format('Y-m-d');
            foreach ($day->room as $room) {
                $roomName = Values::text($room['name'], 255);
                if (null !== $roomName && !isset($rooms[$roomName])) {
                    $rooms[$roomName] = new ParsedRoom($roomName, Values::uuid(Values::text($room['guid']))?->toRfc4122());
                }

                foreach ($room->event as $event) {
                    $fields = ['id' => Values::text($event['id']), 'code' => Values::text($event['code']), 'guid' => Values::text($event['guid'])];
                    foreach (self::TALK_FIELDS as $field) {
                        $fields[$field] = Values::text($event->{$field} ?? null);
                    }
                    $fields['do_not_record'] = Values::text($event->recording->optout ?? null);

                    $persons = [];
                    foreach ($event->persons->person ?? [] as $person) {
                        $persons[] = ['name' => Values::text($person, 255), 'guid' => Values::text($person['guid']), 'id' => Values::text($person['id'], 50)];
                    }

                    try {
                        $talk = TalkBuilder::build($fields, $persons, $roomName, $dayDate, $acronym, $timeZone);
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
            format: ScheduleFormat::Xml,
            title: $title,
            acronym: $acronym,
            version: Values::text($xml->version ?? null, 255),
            timeZone: $timeZoneName,
            startDate: Values::date(Values::text($conference->start ?? null)),
            endDate: Values::date(Values::text($conference->end ?? null)),
            rooms: array_values($rooms),
            talks: $talks,
            warnings: $warnings,
        );
    }
}
