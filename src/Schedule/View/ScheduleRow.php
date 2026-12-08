<?php

namespace App\Schedule\View;

use App\Entity\Talk;
use App\Entity\TalkMark;

/**
 * A talk in the schedule, with what the current user stored about it.
 */
final readonly class ScheduleRow
{
    /**
     * @param list<string>   $tags
     * @param list<TalkMark> $groupMarks marks that fellow group members shared
     */
    public function __construct(
        public Talk $talk,
        public ?TalkMark $mark,
        public array $tags,
        public int $commentCount,
        public array $groupMarks = [],
    ) {
    }

    public function hasUserData(): bool
    {
        return null !== $this->mark || [] !== $this->tags || $this->commentCount > 0;
    }
}
