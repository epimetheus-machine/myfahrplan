<?php

namespace App\Schedule\Parser;

use App\Schedule\InvalidScheduleException;
use App\Schedule\Model\ParsedRoom;
use App\Schedule\Model\ParsedSchedule;
use App\Schedule\Model\ParsedTalk;
use App\Schedule\ScheduleFormat;
use Sabre\VObject\Component;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\DateTimeParser;
use Sabre\VObject\InvalidDataException;
use Sabre\VObject\ParseException;
use Sabre\VObject\Property;
use Sabre\VObject\Property\ICalendar\DateTime;
use Sabre\VObject\Reader;

/**
 * Reads an iCalendar file with one event per talk, such as Indico's export
 * of a conference's contributions (event.ics?scope=contribution).
 *
 * iCalendar has no conference title or rooms: the title is the calendar's
 * name, if it has one, and rooms are the events' locations. Speakers are read
 * from a first description line like "Speakers: Ada (Uni A), Grace", as
 * Indico writes it.
 */
final class IcsScheduleParser
{
    public function parse(string $content): ParsedSchedule
    {
        try {
            $calendar = Reader::read($content, Reader::OPTION_FORGIVING);
        } catch (ParseException $e) {
            throw new InvalidScheduleException(\sprintf('The iCalendar file is invalid: %s', $e->getMessage()), previous: $e);
        }
        if (!$calendar instanceof VCalendar) {
            throw new InvalidScheduleException('The file is not an iCalendar file.');
        }

        $timeZoneName = Values::timeZone(Values::text(self::text($calendar, 'X-WR-TIMEZONE')));
        $timeZone = new \DateTimeZone($timeZoneName ?? 'UTC');
        // Indico appends the venue to each location: "Room (Venue)".
        $isIndico = str_contains(strtoupper((string) self::text($calendar, 'PRODID')), 'INDICO');

        $talks = [];
        $warnings = [];
        foreach ($calendar->select('VEVENT') as $event) {
            if (!$event instanceof VEvent) {
                continue;
            }
            try {
                $talks[] = self::talk($event, $timeZone, $isIndico);
            } catch (InvalidScheduleException $e) {
                $warnings[] = $e->getMessage();
            }
        }

        $rooms = array_values(array_unique(array_filter(array_map(static fn (ParsedTalk $talk): ?string => $talk->room, $talks))));
        natcasesort($rooms);
        $days = array_map(static fn (ParsedTalk $talk): string => $talk->start->setTimezone($timeZone)->format('Y-m-d'), $talks);

        return new ParsedSchedule(
            format: ScheduleFormat::Ics,
            title: Values::text(self::text($calendar, 'X-WR-CALNAME'), 255),
            acronym: null,
            version: null,
            timeZone: $timeZoneName,
            startDate: [] === $days ? null : Values::date(min($days)),
            endDate: [] === $days ? null : Values::date(max($days)),
            rooms: array_map(static fn (string $room): ParsedRoom => new ParsedRoom($room), array_values($rooms)),
            talks: $talks,
            warnings: $warnings,
        );
    }

    /**
     * @throws InvalidScheduleException
     */
    private static function talk(VEvent $event, \DateTimeZone $timeZone, bool $isIndico): ParsedTalk
    {
        $uid = Values::text(self::text($event, 'UID'));
        $title = Values::text(self::text($event, 'SUMMARY'));
        $url = Values::url(Values::text(self::text($event, 'URL')));

        $start = self::property($event, 'DTSTART');
        $end = self::property($event, 'DTEND');
        $duration = self::text($event, 'DURATION');
        if ($start instanceof DateTime && !$start->hasTime()) {
            throw new InvalidScheduleException(\sprintf('Skipped the talk "%s": it lasts all day.', mb_substr($title ?? $uid ?? 'unknown', 0, 80)));
        }
        $startsAt = $start instanceof DateTime ? $start->getDateTime($timeZone) : null;
        $endsAt = $end instanceof DateTime ? $end->getDateTime($timeZone) : null;
        if (null !== $startsAt && null === $endsAt && null !== $duration) {
            try {
                $interval = DateTimeParser::parseDuration($duration);
                $endsAt = $interval instanceof \DateInterval ? $startsAt->add($interval) : null;
            } catch (InvalidDataException) {
            }
        }

        [$persons, $description] = self::speakers(self::text($event, 'DESCRIPTION') ?? '');
        // Indico ends the description with the talk's URL.
        if (null !== $url && str_ends_with($description, $url)) {
            $description = trim(substr($description, 0, -\strlen($url)));
        }

        $room = Values::text(self::text($event, 'LOCATION'), 255);
        if ($isIndico && null !== $room) {
            $room = Values::text(preg_replace('/\s*\([^()]*\)$/', '', $room) ?? $room);
        }

        return TalkBuilder::build([
            // A stable guid from the UID, which is rarely a UUID.
            'guid' => Values::talkGuid($uid, null, $uid)?->toRfc4122(),
            'id' => $uid,
            'title' => $title,
            'date' => $startsAt?->format(\DATE_ATOM),
            'end' => $endsAt?->format(\DATE_ATOM),
            'room' => $room,
            'abstract' => $description,
            'track' => self::property($event, 'CATEGORIES')?->getParts()[0] ?? null,
            'url' => $url,
        ], $persons, null, null, null, $timeZone);
    }

    /**
     * The speakers from a first line like "Speakers: Ada (Uni A), Grace",
     * and the description without it.
     *
     * @return array{list<array{name: ?string, guid: ?string, id: ?string}>, string}
     */
    private static function speakers(string $description): array
    {
        if (1 !== preg_match('/^Speakers?: ([^\n]*)\n*/', $description, $match)) {
            return [[], $description];
        }

        // Names are separated by commas; affiliations in parentheses, which
        // can contain commas and parentheses themselves, are left out.
        $names = [''];
        $depth = 0;
        foreach (mb_str_split($match[1]) as $character) {
            if ('(' === $character) {
                ++$depth;
            } elseif (')' === $character) {
                $depth = max(0, $depth - 1);
            } elseif (',' === $character && 0 === $depth) {
                $names[] = '';
            } elseif (0 === $depth) {
                $names[array_key_last($names)] .= $character;
            }
        }

        $persons = [];
        foreach ($names as $name) {
            $name = Values::text($name);
            if (null !== $name) {
                $persons[] = ['name' => $name, 'guid' => null, 'id' => null];
            }
        }

        return [$persons, trim(substr($description, \strlen($match[0])))];
    }

    private static function property(Component $component, string $name): ?Property
    {
        foreach ($component->select($name) as $property) {
            if ($property instanceof Property) {
                return $property;
            }
        }

        return null;
    }

    private static function text(Component $component, string $name): ?string
    {
        $property = self::property($component, $name);

        return null === $property ? null : $property->getValue();
    }
}
