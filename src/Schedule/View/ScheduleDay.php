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
     * The index of the first talk that hasn't started, which the current time
     * is shown above in the list, or the number of talks if all have; null
     * before the first and after the last talk. By start like the list, so a
     * long talk doesn't hold it up. app.js moves it on in the same way.
     */
    public function nextRow(\DateTimeImmutable $now): ?int
    {
        if ($now < $this->startsAt() || $now >= $this->endsAt()) {
            return null;
        }

        return array_find_key($this->rows, static fn (ScheduleRow $row): bool => $row->talk->getStartsAt() > $now) ?? \count($this->rows);
    }
}
