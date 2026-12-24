<?php

namespace App\Schedule\View;

use App\Entity\TalkMark;

/**
 * A marked talk that overlaps with the shown one, as a bar on its timeline.
 * Positions are in percent of the timeline's width.
 */
final readonly class TalkOverlap
{
    public function __construct(
        public TalkMark $mark,
        /** How long both talks run at once. */
        public int $minutes,
        public float $start,
        public float $width,
        /** The part of the bar during which both talks run. */
        public float $overlapStart,
        public float $overlapWidth,
    ) {
    }
}
