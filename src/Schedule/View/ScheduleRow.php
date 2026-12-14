<?php

namespace App\Schedule\View;

use App\Entity\Talk;
use App\Entity\TalkMark;
use App\Entity\TalkWatch;

/**
 * A talk in the schedule, with what the current user stored about it.
 */
final readonly class ScheduleRow
{
    /**
     * @param list<string>   $tags
     * @param list<TalkMark> $groupMarks      marks that fellow group members shared
     * @param bool           $favoriteSpeaker whether a speaker is one of the user's favorites
     * @param bool           $new             whether the talk was added since the user last reviewed the new talks
     */
    public function __construct(
        public Talk $talk,
        public ?TalkMark $mark,
        public array $tags,
        public int $commentCount,
        public array $groupMarks = [],
        public bool $favoriteSpeaker = false,
        public ?TalkWatch $watch = null,
        public bool $new = false,
    ) {
    }

    public function hasUserData(): bool
    {
        return null !== $this->mark || null !== $this->watch || [] !== $this->tags || $this->commentCount > 0;
    }
}
