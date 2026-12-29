<?php

namespace App\Schedule\View\Fahrplan;

use App\Entity\Talk;
use App\Schedule\View\ScheduleView;

/**
 * Builds the Fahrplan view from the schedule view, without any mapping kept
 * by hand: track codes come from the track names, platform numbers from the
 * rooms' order.
 */
final class FahrplanBuilder
{
    /** The code of talks without a track: "not a track". */
    public const string NO_TRACK = 'NAT';

    /** Hours per bar on a single day, as on a printed timetable. */
    private const int HOURS_PER_SECTION = 3;

    /** Talks this short, or shorter, are commuter trains (S-Bahn). */
    public const int SHORT_MINUTES = 10;

    /** Talks this long, or longer, are night trains. */
    public const int NIGHT_TRAIN_MINUTES = 90;

    private const array FILLER_WORDS = ['a', 'an', 'and', 'at', 'for', 'in', 'of', 'on', 'the', 'to', 'und', 'with'];

    public function build(ScheduleView $view, \DateTimeZone $timeZone): Fahrplan
    {
        $trackCodes = self::trackCodes($view->tracks);
        $platforms = [];
        foreach ($view->rooms as $index => $room) {
            $platforms[$room->getId()->toRfc4122()] = $index + 1;
        }
        $dayNumbers = [];
        foreach ($view->allDays as $index => $day) {
            $dayNumbers[$day->format('Y-m-d')] = $index + 1;
        }

        // All days, or what is left of them: a bar per day; a single day or the now view: a bar per few hours.
        $byDay = null === $view->filter->day || $view->filter->isUpcoming();
        $sections = [];
        foreach ($view->days as $day) {
            foreach ($day->rows as $row) {
                $talk = $row->talk;
                $label = $byDay
                    ? \sprintf('Tag %d', $dayNumbers[$day->date->format('Y-m-d')] ?? 0)
                    : self::hoursLabel($talk->getStartsAt()->setTimezone($timeZone));
                $room = $talk->getRoom();
                $fahrplanRow = new FahrplanRow(
                    $talk,
                    null === $talk->getTrack() ? self::NO_TRACK : ($trackCodes[$talk->getTrack()] ?? self::NO_TRACK),
                    self::trainNumber($talk),
                    null === $room ? null : ($platforms[$room->getId()->toRfc4122()] ?? null),
                    $room?->isMainStage() ?? false,
                    $talk->getDurationMinutes() <= self::SHORT_MINUTES,
                    $talk->getDurationMinutes() >= self::NIGHT_TRAIN_MINUTES,
                    1 === preg_match('/^[a-z ]+$/i', $talk->getTitle()),
                );

                $last = array_key_last($sections);
                if (null !== $last && $sections[$last]['label'] === $label) {
                    $sections[$last]['rows'][] = $fahrplanRow;
                } else {
                    $sections[] = ['label' => $label, 'rows' => [$fahrplanRow]];
                }
            }
        }

        return new Fahrplan(
            array_map(static fn (array $section): FahrplanSection => new FahrplanSection($section['label'], $section['rows']), $sections),
            $trackCodes,
            $view->rooms,
        );
    }

    /**
     * A short, unique code for each track, like "ESP" for "Ethics, Society
     * and Politics" or "SCN" for "Science".
     *
     * @param list<string> $tracks
     *
     * @return array<string, string>
     */
    public static function trackCodes(array $tracks): array
    {
        $codes = [];
        foreach ($tracks as $track) {
            $code = self::trackCode($track);
            // Two tracks with the same code: the later ones get a number.
            for ($candidate = $code, $i = 2; \in_array($candidate, $codes, true) || self::NO_TRACK === $candidate; ++$i) {
                $candidate = $code.$i;
            }
            $codes[$track] = $candidate;
        }

        return $codes;
    }

    public static function trackCode(string $track): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $track) ?: $track;
        $words = array_values(array_filter(
            preg_split('/[^A-Za-z0-9]+/', $ascii) ?: [],
            static fn (string $word): bool => '' !== $word && !\in_array(strtolower($word), self::FILLER_WORDS, true),
        ));

        $code = match (\count($words)) {
            // "Ethics, Society and Politics": the initials, up to four.
            0 => self::NO_TRACK,
            1 => self::shorten($words[0]),
            // "Security and Hacking": the first word's first consonant, then the second's initial.
            2 => $words[0][0].(self::consonants($words[0])[0] ?? '').$words[1][0],
            default => implode('', array_map(static fn (string $word): string => $word[0], \array_slice($words, 0, 4))),
        };

        return strtoupper($code);
    }

    /**
     * Short words stay whole ("DNS", "Rust"); longer ones keep their first
     * letter and the next two consonants ("Science" becomes "SCN").
     */
    private static function shorten(string $word): string
    {
        return \strlen($word) <= 4 ? $word : substr($word[0].self::consonants($word), 0, 3);
    }

    /**
     * The consonants and digits after the first letter.
     */
    private static function consonants(string $word): string
    {
        return preg_replace('/[aeiou]/i', '', substr($word, 1)) ?? '';
    }

    /**
     * The talk's number in the source, as far as it is one; otherwise a
     * number derived from its guid, so it stays the same.
     */
    private static function trainNumber(Talk $talk): string
    {
        $sourceId = $talk->getSourceId();
        if (null !== $sourceId && 1 === preg_match('/^\d+$/', $sourceId)) {
            return substr($sourceId, 0, 5);
        }

        return (string) (crc32($talk->getGuid()->toRfc4122()) % 90000 + 10000);
    }

    private static function hoursLabel(\DateTimeImmutable $start): string
    {
        $from = intdiv((int) $start->format('G'), self::HOURS_PER_SECTION) * self::HOURS_PER_SECTION;

        return \sprintf('%02d.00 — %02d.00', $from, ($from + self::HOURS_PER_SECTION) % 24);
    }
}
