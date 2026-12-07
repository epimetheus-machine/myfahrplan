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
     * @param list<string> $tags
     */
    public function __construct(
        public Talk $talk,
        public ?TalkMark $mark,
        public array $tags,
        public int $commentCount,
    ) {
    }

    public function hasUserData(): bool
    {
        return null !== $this->mark || [] !== $this->tags || $this->commentCount > 0;
    }
}
