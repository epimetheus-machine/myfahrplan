<?php

namespace App\Schedule\Parser;

use App\Schedule\InvalidScheduleException;
use App\Schedule\Model\ParsedPerson;
use App\Schedule\Model\ParsedTalk;

/**
 * Builds a ParsedTalk from the fields that schedule.xml and schedule.json share.
 */
final class TalkBuilder
{
    /**
     * @param array<string, mixed>                                   $fields  the talk's fields, by their name in the schedule
     * @param list<array{name: ?string, guid: ?string, id: ?string}> $persons
     *
     * @throws InvalidScheduleException if the talk cannot be imported; the message says why
     */
    public static function build(array $fields, array $persons, ?string $defaultRoom, ?string $dayDate, ?string $acronym, \DateTimeZone $timeZone): ParsedTalk
    {
        $id = Values::text($fields['id'] ?? null, 50) ?? Values::text($fields['code'] ?? null, 50);
        $title = Values::text($fields['title'] ?? null);
        $label = null !== $title ? \sprintf('"%s"', mb_substr($title, 0, 80)) : \sprintf('with id %s', $id ?? 'unknown');

        if (null === $title) {
            throw new InvalidScheduleException(\sprintf('Skipped the talk %s: it has no title.', $label));
        }

        $guid = Values::talkGuid(Values::text($fields['guid'] ?? null), $acronym, $id);
        if (null === $guid) {
            throw new InvalidScheduleException(\sprintf('Skipped the talk %s: it has neither a guid nor an id.', $label));
        }

        $start = Values::dateTime(Values::text($fields['date'] ?? null), $timeZone);
        $startTime = Values::text($fields['start'] ?? null);
        if (null === $start && null !== $dayDate && null !== $startTime && 1 === preg_match('/^\d{1,2}:\d{2}$/', $startTime)) {
            $start = Values::dateTime($dayDate.' '.$startTime, $timeZone);
        }
        if (null === $start) {
            throw new InvalidScheduleException(\sprintf('Skipped the talk %s: it has no valid start time.', $label));
        }

        $duration = Values::duration(Values::text($fields['duration'] ?? null));
        $end = Values::dateTime(Values::text($fields['end'] ?? null), $timeZone);
        if (null === $duration && null !== $end && $end >= $start) {
            $duration = intdiv($end->getTimestamp() - $start->getTimestamp(), 60);
        }

        $parsedPersons = [];
        foreach ($persons as $person) {
            if (null === $person['name']) {
                continue;
            }
            $parsedPersons[] = ParsedPerson::create($person['name'], Values::uuid($person['guid'])?->toRfc4122(), $person['id']);
        }

        return new ParsedTalk(
            guid: $guid,
            title: $title,
            start: $start,
            durationMinutes: $duration ?? 0,
            room: Values::text($fields['room'] ?? null, 255) ?? $defaultRoom,
            location: Values::text($fields['location'] ?? null, 255),
            sourceId: $id,
            slug: Values::text($fields['slug'] ?? null, 255),
            subtitle: Values::text($fields['subtitle'] ?? null),
            abstract: Values::richText($fields['abstract'] ?? null),
            description: Values::richText($fields['description'] ?? null),
            track: Values::text($fields['track'] ?? null, 255),
            type: Values::text($fields['type'] ?? null, 100),
            language: Values::text($fields['language'] ?? null, 20),
            url: Values::url(Values::text($fields['url'] ?? null)),
            doNotRecord: Values::bool($fields['do_not_record'] ?? null),
            persons: $parsedPersons,
            day: Values::date($dayDate),
            code: Values::text($fields['code'] ?? null, 50) ?? self::codeFromUrl(Values::text($fields['url'] ?? null)),
        );
    }

    /**
     * pretalx's code from a talk URL such as https://cfp.example.org/40c3/talk/3XCCN3/,
     * for its XML export, which has no code attribute. Only uppercase letters
     * and digits, with a letter: numeric ids of other tools are not codes.
     */
    private static function codeFromUrl(?string $url): ?string
    {
        if (null === $url || 1 !== preg_match('#/talk/([A-Z0-9]{4,20})/?(?:[?\#].*)?$#', $url, $match) || 1 !== preg_match('/[A-Z]/', $match[1])) {
            return null;
        }

        return $match[1];
    }
}
