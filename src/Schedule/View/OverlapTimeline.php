<?php

namespace App\Schedule\View;

use App\Entity\MarkLevel;
use App\Entity\Talk;
use App\Entity\TalkMark;

/**
 * A talk and the user's marked talks that overlap with it, as bars on a common
 * time axis. The axis reaches from the first start to the last end, but not
 * further from the talk than its own duration (at least half an hour), so
 * that a workshop of several hours doesn't squeeze everything else.
 */
final readonly class OverlapTimeline
{
    private const int MIN_MARGIN = 30 * 60;

    /** @var list<TalkOverlap> */
    public array $overlaps;
    /** Whether the user can't make both: a talk to watch later is no reason to worry. */
    public bool $isConflict;
    /** Where the talk itself is, in percent of the timeline's width. */
    public float $start;
    public float $width;

    /**
     * @param list<TalkMark> $marks the marks on overlapping talks
     */
    public function __construct(Talk $talk, array $marks)
    {
        $start = $talk->getStartsAt()->getTimestamp();
        $end = $talk->getEndsAt()->getTimestamp();
        $margin = max(self::MIN_MARGIN, $end - $start);

        $starts = array_map(static fn (TalkMark $mark): int => $mark->getTalk()->getStartsAt()->getTimestamp(), $marks);
        $ends = array_map(static fn (TalkMark $mark): int => $mark->getTalk()->getEndsAt()->getTimestamp(), $marks);
        $from = max($start - $margin, min([$start, ...$starts]));
        $to = min($end + $margin, max([$end, ...$ends]));
        $percent = static fn (int $time): float => round(100 * (min($to, max($from, $time)) - $from) / max(1, $to - $from), 3);

        $overlaps = [];
        foreach ($marks as $i => $mark) {
            $overlapStart = max($start, $starts[$i]);
            $overlapEnd = min($end, $ends[$i]);
            $overlaps[] = new TalkOverlap(
                $mark,
                intdiv($overlapEnd - $overlapStart, 60),
                $percent($starts[$i]),
                $percent($ends[$i]) - $percent($starts[$i]),
                $percent($overlapStart),
                $percent($overlapEnd) - $percent($overlapStart),
            );
        }

        $this->overlaps = $overlaps;
        $this->isConflict = array_any($marks, static fn (TalkMark $mark): bool => MarkLevel::WatchLater !== $mark->getLevel());
        $this->start = $percent($start);
        $this->width = $percent($end) - $percent($start);
    }
}
