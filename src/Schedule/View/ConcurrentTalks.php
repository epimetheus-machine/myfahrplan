<?php

namespace App\Schedule\View;

use App\Entity\Talk;
use App\Entity\TalkMark;

/**
 * The talks that overlap with a talk, for a user: the ones they marked, which
 * conflict with it, apart from all others. No talk is in two of the lists.
 */
final readonly class ConcurrentTalks
{
    /**
     * @param list<TalkMark> $marked        the user's marks, by level, start and room
     * @param list<Talk>     $mainStages    other talks on the main stages, by start and room
     * @param list<Talk>     $others        all remaining talks, by start and room
     * @param bool           $hasMainStages whether the conference has main stages at all
     */
    public function __construct(
        public array $marked = [],
        public array $mainStages = [],
        public array $others = [],
        public bool $hasMainStages = false,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->marked && [] === $this->mainStages && [] === $this->others;
    }
}
