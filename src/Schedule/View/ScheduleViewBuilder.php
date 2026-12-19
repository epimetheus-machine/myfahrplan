<?php

namespace App\Schedule\View;

use App\Entity\Conference;
use App\Entity\ConferencePerson;
use App\Entity\Room;
use App\Entity\User;
use App\Repository\GroupMembershipRepository;
use App\Repository\SpeakerFavoriteRepository;
use App\Repository\TalkChangeRepository;
use App\Repository\TalkCommentRepository;
use App\Repository\TalkMarkRepository;
use App\Repository\TalkRepository;
use App\Repository\TalkTagRepository;
use App\Repository\TalkWatchRepository;

/**
 * Builds a user's view of a conference schedule.
 *
 * Filtering happens in PHP: even large conferences have only a few hundred
 * talks, all of which are needed for the filter options anyway.
 */
final class ScheduleViewBuilder
{
    public function __construct(
        private readonly TalkRepository $talks,
        private readonly TalkMarkRepository $marks,
        private readonly TalkTagRepository $tags,
        private readonly TalkCommentRepository $comments,
        private readonly GroupMembershipRepository $memberships,
        private readonly SpeakerFavoriteRepository $favorites,
        private readonly TalkWatchRepository $watches,
        private readonly TalkChangeRepository $changes,
    ) {
    }

    /**
     * @param string|null             $today      Y-m-d in the conference's time zone: if the
     *                                            conference has talks that day, the filter
     *                                            defaults to it
     * @param \DateTimeImmutable|null $seenAt     when the user last reviewed the new talks
     * @param bool                    $mainStages the main stages choice, unless the
     *                                            filter has one: the user's last one, or
     *                                            the default
     * @param \DateTimeImmutable|null $now        the current time, for the now view
     */
    public function build(Conference $conference, User $user, ScheduleFilter $filter, ?string $today = null, bool $mainStages = true, ?\DateTimeImmutable $now = null, ?\DateTimeImmutable $seenAt = null): ScheduleView
    {
        $marks = $this->marks->findByUserAndConference($user, $conference);
        $watches = $this->watches->findByUserAndConference($user, $conference);
        $tags = $this->tags->findLabelsByUserAndConference($user, $conference);
        $comments = $this->comments->countByUserAndConference($user, $conference);
        $fellows = $this->memberships->findFellowMemberIds($user, $conference);
        $groupMarks = $this->marks->findSharedByConference($fellows, $conference);
        $favoriteIds = $this->favorites->findIdentityIdsByUser($user);
        $newIds = null === $seenAt ? [] : array_flip($this->changes->findCreatedTalkIdsSince($conference, $seenAt));

        $rows = [];
        $days = [];
        $rooms = [];
        $tracks = [];
        $languages = [];
        $noRoomCount = 0;
        foreach ($this->talks->findForSchedule($conference) as $talk) {
            $id = $talk->getId()->toRfc4122();
            $favoriteSpeaker = [] !== array_filter($talk->getPersons(), static fn (ConferencePerson $person): bool => \in_array($person->getSpeakerIdentity()?->getId()->toRfc4122(), $favoriteIds, true));
            $row = new ScheduleRow($talk, $marks[$id] ?? null, $tags[$id] ?? [], $comments[$id] ?? 0, $groupMarks[$id] ?? [], $favoriteSpeaker, $watches[$id] ?? null, isset($newIds[$id]));

            // Cancelled talks only matter to users who stored something about them.
            if ($talk->isCancelled() && !$row->hasUserData()) {
                continue;
            }

            $rows[] = $row;
            $days[$talk->getDay()->format('Y-m-d')] = $talk->getDay();
            if (null !== $room = $talk->getRoom()) {
                $rooms[$room->getId()->toRfc4122()] = $room;
            } else {
                ++$noRoomCount;
            }
            if (null !== $track = $talk->getTrack()) {
                $tracks[$track] = $track;
            }
            if (null !== $language = $talk->getLanguage()) {
                $languages[mb_strtolower($language)] = mb_strtolower($language);
            }
        }

        if (null !== $today && isset($days[$today])) {
            $filter = $filter->withDefaultDay($today);
        }

        // Only conferences with main stages can be narrowed to them.
        $hasMainStages = [] !== array_filter($rooms, static fn (Room $room): bool => $room->isMainStage());
        if ($hasMainStages) {
            $filter = $filter->withDefaultMainStages($mainStages);
        }
        $mainStagesOnly = $hasMainStages && $filter->narrowsToMainStages();
        // Talks without a room, among talks in rooms, have a tab of their own:
        // schedule.v2.json can have many at once, which would crowd the days.
        $hasNoRoomTab = $noRoomCount > 0 && [] !== $rooms;
        $hidesNoRoom = $hasNoRoomTab && $filter->hidesTalksWithoutRoom();

        $firstStart = [] === $rows ? null : min(array_map(static fn (ScheduleRow $row): \DateTimeImmutable => $row->talk->getStartsAt(), $rows));
        $lastEnd = [] === $rows ? null : max(array_map(static fn (ScheduleRow $row): \DateTimeImmutable => $row->talk->getEndsAt(), $rows));
        // The now view shows the running talks and those starting in the next hours.
        $windowEnd = $filter->isNow() && null !== $now ? $now->modify(\sprintf('+%d hours', $filter->hours)) : null;

        $byDay = [];
        $shown = 0;
        $nextStart = null;
        foreach ($rows as $row) {
            if (!$this->matches($row, $filter) || ($mainStagesOnly && true !== $row->talk->getRoom()?->isMainStage())) {
                continue;
            }
            // The user's own picks stay in their days.
            if ($hidesNoRoom && null === $row->talk->getRoom() && null === $row->mark) {
                continue;
            }
            if ($filter->isNow()) {
                if (null === $now || null === $windowEnd || $row->talk->getEndsAt() <= $now) {
                    continue;
                }
                if ($row->talk->getStartsAt() >= $windowEnd) {
                    $nextStart = min($nextStart ?? $row->talk->getStartsAt(), $row->talk->getStartsAt());
                    continue;
                }
            }
            $byDay[$row->talk->getDay()->format('Y-m-d')][] = $row;
            ++$shown;
        }

        // Enough hours to reach the next talk, at least one more: none are empty at night.
        $moreHours = null;
        if (null !== $nextStart) {
            $moreHours = max($filter->hours + 1, (int) ceil(($nextStart->getTimestamp() - $now->getTimestamp() + 1) / 3600));
            $moreHours = $moreHours > ScheduleFilter::MAX_HOURS ? null : $moreHours;
        }

        // The now view: how many talks are running, whatever the filter; on main stages if only some rooms are.
        $runningCount = null;
        $runningMainStageCount = null;
        if ($filter->isNow() && null !== $now) {
            $running = array_filter($rows, static fn (ScheduleRow $row): bool => !$row->talk->isCancelled() && $row->talk->getStartsAt() <= $now && $row->talk->getEndsAt() > $now);
            $runningCount = \count($running);
            if ($hasMainStages && [] !== array_filter($rooms, static fn (Room $room): bool => !$room->isMainStage())) {
                $runningMainStageCount = \count(array_filter($running, static fn (ScheduleRow $row): bool => true === $row->talk->getRoom()?->isMainStage()));
            }
        }

        ksort($byDay);
        ksort($days);
        usort($rooms, static fn (Room $a, Room $b): int => [$a->getPosition(), $a->getName()] <=> [$b->getPosition(), $b->getName()]);
        natcasesort($tracks);
        ksort($languages);

        return new ScheduleView(
            filter: $filter,
            days: array_map(static fn (string $day, array $dayRows): ScheduleDay => new ScheduleDay($days[$day], $dayRows), array_keys($byDay), array_values($byDay)),
            shownCount: $shown,
            totalCount: \count($rows),
            allDays: array_values($days),
            rooms: $rooms,
            tracks: array_values($tracks),
            languages: array_values($languages),
            tags: $this->tags->findLabelsByUser($user, $conference),
            inGroup: $this->memberships->isInGroupFor($user, $conference),
            favoriteSpeakerIds: $favoriteIds,
            hasMainStages: $hasMainStages,
            firstStart: $firstStart,
            lastEnd: $lastEnd,
            moreHours: $moreHours,
            runningCount: $runningCount,
            runningMainStageCount: $runningMainStageCount,
            newCount: \count(array_filter($rows, static fn (ScheduleRow $row): bool => $row->new)),
            seenAt: $seenAt,
            noRoomCount: $hasNoRoomTab ? $noRoomCount : 0,
            newRooms: null === $seenAt ? [] : array_values(array_filter($rooms, static fn (Room $room): bool => $room->getCreatedAt() > $seenAt)),
        );
    }

    private function matches(ScheduleRow $row, ScheduleFilter $filter): bool
    {
        $talk = $row->talk;

        if (null !== $filter->day && !$filter->isNow() && $talk->getDay()->format('Y-m-d') !== $filter->day) {
            return false;
        }
        if ($filter->isNoRoom()) {
            if (null !== $talk->getRoom()) {
                return false;
            }
        } elseif (null !== $filter->room && $talk->getRoom()?->getId()->toRfc4122() !== $filter->room) {
            return false;
        }
        if (null !== $filter->track && $talk->getTrack() !== $filter->track) {
            return false;
        }
        if (null !== $filter->language && mb_strtolower($talk->getLanguage() ?? '') !== $filter->language) {
            return false;
        }
        if (null !== $filter->tag && !\in_array($filter->tag, $row->tags, true)) {
            return false;
        }

        $match = match ($filter->mark) {
            null => true,
            ScheduleFilter::MARKED => null !== $row->mark,
            ScheduleFilter::UNMARKED => null === $row->mark,
            ScheduleFilter::WATCHED => null !== $row->watch,
            ScheduleFilter::UNWATCHED => null === $row->watch,
            ScheduleFilter::GROUPS => null !== $row->mark || [] !== $row->groupMarks,
            ScheduleFilter::FAVORITES => $row->favoriteSpeaker,
            ScheduleFilter::NEW => $row->new,
            default => $row->mark?->getLevel()->value === $filter->mark,
        };
        if (!$match) {
            return false;
        }

        if (null !== $filter->query) {
            $haystack = implode("\n", [
                $talk->getTitle(),
                $talk->getSubtitle() ?? '',
                $talk->getTrack() ?? '',
                $talk->getAbstract() ?? '',
                $talk->getDescription() ?? '',
                ...array_map(static fn (ConferencePerson $person): string => $person->getName(), $talk->getPersons()),
            ]);

            return false !== mb_stripos($haystack, $filter->query);
        }

        return true;
    }
}
