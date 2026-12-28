<?php

namespace App\Schedule\View;

final readonly class ScheduleDay
{
    /**
     * @param non-empty-list<ScheduleRow> $rows by start
     */
    public function __construct(
        public \DateTimeImmutable $date,
        public array $rows,
    ) {
    }

    /**
     * The start of the first talk.
     */
    public function startsAt(): \DateTimeImmutable
    {
        return $this->rows[0]->talk->getStartsAt();
    }

    /**
     * The end of the talk that ends last.
     */
    public function endsAt(): \DateTimeImmutable
    {
        return max(array_map(static fn (ScheduleRow $row): \DateTimeImmutable => $row->talk->getEndsAt(), $this->rows));
    }

    /**
     * Where the current time is in the list: the index of a row, and how far
     * down that row, from 0 to 1; null before the first and after the last talk.
     *
     * The talks that start at the same time share the time until the next
     * ones start, or the day ends. app.js moves the marker on in the same way.
     *
     * @return array{row: int, offset: float}|null
     */
    public function positionAt(\DateTimeImmutable $now): ?array
    {
        if ($now < $this->startsAt() || $now >= $this->endsAt()) {
            return null;
        }

        $first = 0;
        $next = \count($this->rows);
        foreach ($this->rows as $i => $row) {
            if ($row->talk->getStartsAt() > $now) {
                $next = $i;
                break;
            }
            if ($row->talk->getStartsAt() > $this->rows[$first]->talk->getStartsAt()) {
                $first = $i;
            }
        }

        $from = $this->rows[$first]->talk->getStartsAt()->getTimestamp();
        $to = ($this->rows[$next] ?? null)?->talk->getStartsAt()->getTimestamp() ?? $this->endsAt()->getTimestamp();
        $position = ($now->getTimestamp() - $from) / ($to - $from) * ($next - $first);

        return ['row' => $first + (int) $position, 'offset' => (float) ($position - (int) $position)];
    }
}
