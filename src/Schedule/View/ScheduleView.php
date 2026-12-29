<?php

namespace App\Schedule\View;

use App\Entity\Room;
use App\Entity\User;

final readonly class ScheduleView
{
    /**
     * @param list<ScheduleDay>        $days                  the talks that match the filter, by day
     * @param list<\DateTimeImmutable> $allDays
     * @param list<Room>               $rooms
     * @param list<string>             $tracks
     * @param list<string>             $languages             the talks' language codes, lowercase
     * @param list<string>             $tags                  the user's tags in this conference
     * @param bool                     $inGroup               whether the user is in a group for the conference
     * @param list<User>               $groupMembers          the other members of these groups, by name
     * @param list<string>             $favoriteSpeakerIds    the user's favorite speaker identities
     * @param bool                     $hasMainStages         whether the schedule can be narrowed to main stages
     * @param \DateTimeImmutable|null  $firstStart            when the first talk starts, null without talks
     * @param \DateTimeImmutable|null  $lastEnd               when the last talk ends, null without talks
     * @param int|null                 $moreHours             in the now view: the hours to show the next talks after those shown, if any
     * @param int|null                 $runningCount          in the now view: the talks running, whatever the filter
     * @param int|null                 $runningMainStageCount in the now view: those on main stages, if only some rooms are
     * @param int                      $newCount              the talks added since the user last reviewed the new talks
     * @param \DateTimeImmutable|null  $seenAt                when the user last reviewed the new talks
     * @param list<Room>               $newRooms              the rooms with talks found since then
     * @param int                      $noRoomCount           the talks without a room, if they get a tab of their own: only among talks in rooms
     * @param list<string>             $hiddenRoomIds         those of $rooms the user hid
     */
    public function __construct(
        public ScheduleFilter $filter,
        public array $days,
        public int $shownCount,
        public int $totalCount,
        public array $allDays,
        public array $rooms,
        public array $tracks,
        public array $tags,
        public bool $inGroup = false,
        public array $languages = [],
        public array $favoriteSpeakerIds = [],
        public bool $hasMainStages = false,
        public ?\DateTimeImmutable $firstStart = null,
        public ?\DateTimeImmutable $lastEnd = null,
        public ?int $moreHours = null,
        public ?int $runningCount = null,
        public ?int $runningMainStageCount = null,
        public int $newCount = 0,
        public ?\DateTimeImmutable $seenAt = null,
        public array $newRooms = [],
        public int $noRoomCount = 0,
        public array $groupMembers = [],
        public array $hiddenRoomIds = [],
    ) {
    }

    /**
     * The tabs: all talks, the user's and their groups' marks, the new talks,
     * the current and the upcoming ones, the days and the talks without a room. Those that can
     * be empty are left out then, unless selected.
     *
     * @return list<ScheduleTab>
     */
    public function tabs(): array
    {
        $days = [];
        foreach ($this->allDays as $day) {
            $days[$day->format('Y-m-d')] = $day;
        }
        $selected = $this->filter->tab();
        $ids = array_keys(array_filter([
            ScheduleFilter::TAB_ALL => true,
            ScheduleFilter::MARKED => true,
            ScheduleFilter::GROUPS => $this->inGroup || ScheduleFilter::GROUPS === $selected,
            ScheduleFilter::NEW => $this->newCount > 0 || ScheduleFilter::NEW === $selected,
            // Always there with talks, so it can be found before the conference.
            ScheduleFilter::NOW => [] !== $days,
            ScheduleFilter::UPCOMING => [] !== $days,
            ...array_fill_keys(array_keys($days), true),
            ScheduleFilter::TAB_NO_ROOM => $this->noRoomCount > 0 || ScheduleFilter::TAB_NO_ROOM === $selected,
        ]));

        return array_map(fn (string $id): ScheduleTab => new ScheduleTab($id, $this->filter->toQueryForTab($id), $id === $selected, $days[$id] ?? null), $ids);
    }

    /**
     * The group member whose marks are chosen, if a single one is.
     */
    public function groupMember(): ?User
    {
        return array_find($this->groupMembers, fn (User $member): bool => $member->getId()->toRfc4122() === $this->filter->group);
    }

    /**
     * The tabs on small screens, without those of the marks, which the bar at
     * the bottom has (see whoseTabs()).
     *
     * @return list<ScheduleTab>
     */
    public function timeTabs(): array
    {
        $tabs = array_filter($this->tabs(), static fn (ScheduleTab $tab): bool => !\in_array($tab->id, [ScheduleFilter::MARKED, ScheduleFilter::GROUPS], true));

        return array_values(array_map(fn (ScheduleTab $tab): ScheduleTab => new ScheduleTab($tab->id, $this->filter->toQueryForTime($tab->id), $tab->id === $this->filter->time(), $tab->day), $tabs));
    }

    /**
     * The bar at the bottom of small screens: all talks, the user's or their
     * groups' marks, at the time chosen.
     *
     * @return list<ScheduleTab>
     */
    public function whoseTabs(): array
    {
        $selected = $this->filter->whose();
        $ids = [ScheduleFilter::TAB_ALL, ScheduleFilter::MARKED];
        if ($this->inGroup || ScheduleFilter::GROUPS === $selected) {
            $ids[] = ScheduleFilter::GROUPS;
        }

        return array_map(fn (string $id): ScheduleTab => new ScheduleTab($id, $this->filter->toQueryForWhose($id), $id === $selected), $ids);
    }
}
