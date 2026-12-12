<?php

namespace App\Schedule\View;

use App\Entity\Room;

/**
 * Lays out the talks of a schedule view as a timeline per day: one column per
 * room, time running downwards in 5-minute slots.
 *
 * Talks that overlap in the same room get lanes of their own, so they never
 * cover each other.
 */
final class TimelineBuilder
{
    public const int SLOT_MINUTES = 5;
    private const int SLOTS_PER_HOUR = 60 / self::SLOT_MINUTES;

    /** Grid line of the first room column; the first column holds the hours. */
    private const int FIRST_ROOM_COLUMN = 2;

    /**
     * All days get the same columns: every room with talks on any day, as
     * wide as it is on its busiest day. So rooms line up across days, and
     * the days can scroll sideways together.
     *
     * @return list<TimelineDay>
     */
    public function build(ScheduleView $view, \DateTimeZone $timeZone): array
    {
        $roomOrder = [];
        foreach ($view->rooms as $position => $room) {
            $roomOrder[$room->getId()->toRfc4122()] = $position;
        }

        $layouts = array_map(fn (ScheduleDay $day): array => $this->layOutDay($day, $timeZone), $view->days);

        // Rooms in the schedule's order, talks without a room last; lanes on the busiest day.
        $names = [];
        $lanes = [];
        foreach ($layouts as $layout) {
            foreach ($layout['rooms'] as $key => $placed) {
                $names[$key] = $placed[0]['row']->talk->getRoom()?->getName();
                $lanes[$key] = max($lanes[$key] ?? 0, max(array_map(static fn (array $entry): int => $entry['lane'], $placed)) + 1);
            }
        }
        uksort($lanes, static fn (string $a, string $b): int => ($roomOrder[$a] ?? \PHP_INT_MAX) <=> ($roomOrder[$b] ?? \PHP_INT_MAX));

        $rooms = [];
        $columns = [];
        $column = self::FIRST_ROOM_COLUMN;
        foreach ($lanes as $key => $count) {
            $rooms[] = ['name' => $names[$key], 'column' => $column, 'span' => $count];
            $columns[$key] = $column;
            $column += $count;
        }

        return array_map(static function (array $layout) use ($rooms, $columns, $lanes, $column): TimelineDay {
            $items = [];
            foreach ($layout['rooms'] as $key => $placed) {
                foreach ($placed as $entry) {
                    $items[] = new TimelineItem(
                        $entry['row'],
                        $entry['start'],
                        $entry['end'],
                        $columns[$key] + $entry['lane'],
                        $entry['overlaps'] ? 1 : $lanes[$key] - $entry['lane'],
                    );
                }
            }
            // In reading order: by time, then by room.
            usort($items, static fn (TimelineItem $a, TimelineItem $b): int => [$a->slotStart, $a->column] <=> [$b->slotStart, $b->column]);

            return new TimelineDay($layout['day']->date, $rooms, $column - 1, $layout['slotCount'], $layout['hours'], $items);
        }, $layouts);
    }

    /**
     * The hours of a day and its talks in lanes, by room.
     *
     * @return array{day: ScheduleDay, slotCount: int, hours: list<\DateTimeImmutable>, rooms: array<string, non-empty-list<array{row: ScheduleRow, start: int, end: int, lane: int, overlaps: bool}>>}
     */
    private function layOutDay(ScheduleDay $day, \DateTimeZone $timeZone): array
    {
        $first = min(array_map(static fn (ScheduleRow $row): \DateTimeImmutable => $row->talk->getStartsAt(), $day->rows));
        $last = max(array_map(static fn (ScheduleRow $row): \DateTimeImmutable => $row->talk->getEndsAt(), $day->rows));

        // Full hours in the conference's time zone.
        $local = $first->setTimezone($timeZone);
        $origin = $local->setTime((int) $local->format('G'), 0);
        $slotCount = max(1, (int) ceil(self::minutesBetween($origin, $last) / 60)) * self::SLOTS_PER_HOUR;

        $hours = [];
        for ($slot = 0; $slot < $slotCount; $slot += self::SLOTS_PER_HOUR) {
            $hours[] = $origin->modify(\sprintf('+%d minutes', $slot * self::SLOT_MINUTES));
        }

        $byRoom = [];
        foreach ($day->rows as $row) {
            $byRoom[self::roomKey($row->talk->getRoom())][] = $row;
        }

        return [
            'day' => $day,
            'slotCount' => $slotCount,
            'hours' => $hours,
            'rooms' => array_map(fn (array $rows): array => $this->placeInLanes($rows, $origin), $byRoom),
        ];
    }

    /**
     * Assigns each talk the first lane that is free at its start.
     *
     * @param non-empty-list<ScheduleRow> $rows
     *
     * @return non-empty-list<array{row: ScheduleRow, start: int, end: int, lane: int, overlaps: bool}>
     */
    private function placeInLanes(array $rows, \DateTimeImmutable $origin): array
    {
        $placed = [];
        foreach ($rows as $row) {
            $start = intdiv(max(0, self::minutesBetween($origin, $row->talk->getStartsAt())), self::SLOT_MINUTES);
            $end = max($start + 1, (int) ceil(self::minutesBetween($origin, $row->talk->getEndsAt()) / self::SLOT_MINUTES));
            $placed[] = ['row' => $row, 'start' => $start, 'end' => $end, 'lane' => 0, 'overlaps' => false];
        }
        usort($placed, static fn (array $a, array $b): int => [$a['start'], $a['end']] <=> [$b['start'], $b['end']]);

        $laneEnds = [];
        foreach ($placed as $i => $entry) {
            $lane = 0;
            while (isset($laneEnds[$lane]) && $laneEnds[$lane] > $entry['start']) {
                ++$lane;
            }
            $laneEnds[$lane] = $entry['end'];
            $placed[$i]['lane'] = $lane;
        }

        // Talks that overlap another one keep to their lane; the others use the
        // full width of the room from their lane on.
        foreach ($placed as $i => $entry) {
            foreach ($placed as $j => $other) {
                if ($i !== $j && $entry['start'] < $other['end'] && $other['start'] < $entry['end']) {
                    $placed[$i]['overlaps'] = true;
                    break;
                }
            }
        }

        return $placed;
    }

    private static function roomKey(?Room $room): string
    {
        return $room?->getId()->toRfc4122() ?? '';
    }

    private static function minutesBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return intdiv($to->getTimestamp() - $from->getTimestamp(), 60);
    }
}
