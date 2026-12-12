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
     * @return list<TimelineDay>
     */
    public function build(ScheduleView $view, \DateTimeZone $timeZone): array
    {
        $roomOrder = [];
        foreach ($view->rooms as $position => $room) {
            $roomOrder[$room->getId()->toRfc4122()] = $position;
        }

        return array_map(fn (ScheduleDay $day): TimelineDay => $this->buildDay($day, $roomOrder, $timeZone), $view->days);
    }

    /**
     * @param array<string, int> $roomOrder position by room id
     */
    private function buildDay(ScheduleDay $day, array $roomOrder, \DateTimeZone $timeZone): TimelineDay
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

        // Rows by room, rooms in the schedule's order, talks without a room last.
        $byRoom = [];
        foreach ($day->rows as $row) {
            $byRoom[self::roomKey($row->talk->getRoom())][] = $row;
        }
        uksort($byRoom, static fn (string $a, string $b): int => ($roomOrder[$a] ?? \PHP_INT_MAX) <=> ($roomOrder[$b] ?? \PHP_INT_MAX));

        $rooms = [];
        $items = [];
        $column = self::FIRST_ROOM_COLUMN;
        foreach ($byRoom as $key => $rows) {
            $placed = $this->placeInLanes($rows, $origin);
            $lanes = max(array_map(static fn (array $entry): int => $entry['lane'], $placed)) + 1;
            foreach ($placed as $entry) {
                $items[] = new TimelineItem(
                    $entry['row'],
                    $entry['start'],
                    $entry['end'],
                    $column + $entry['lane'],
                    $entry['overlaps'] ? 1 : $lanes - $entry['lane'],
                );
            }
            $rooms[] = ['name' => $rows[0]->talk->getRoom()?->getName(), 'column' => $column, 'span' => $lanes, 'position' => $roomOrder[$key] ?? \count($roomOrder)];
            $column += $lanes;
        }

        // In reading order: by time, then by room.
        usort($items, static fn (TimelineItem $a, TimelineItem $b): int => [$a->slotStart, $a->column] <=> [$b->slotStart, $b->column]);

        return new TimelineDay($day->date, $rooms, $column - 1, $slotCount, $hours, $items);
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
