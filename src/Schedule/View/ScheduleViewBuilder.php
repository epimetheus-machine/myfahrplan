<?php

namespace App\Schedule\View;

use App\Entity\Conference;
use App\Entity\ConferencePerson;
use App\Entity\Room;
use App\Entity\User;
use App\Repository\GroupMembershipRepository;
use App\Repository\HiddenRoomRepository;
use App\Repository\SpeakerFavoriteRepository;
use App\Repository\TalkChangeRepository;
use App\Repository\TalkCommentRepository;
use App\Repository\TalkMarkRepository;
use App\Repository\TalkRepository;
use App\Repository\TalkTagRepository;
use App\Repository\TalkWatchRepository;
use Symfony\Component\Uid\Uuid;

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
        private readonly HiddenRoomRepository $hiddenRooms,
    ) {
    }

    /**
     * @param bool                    $mainStagesOnly whether to show only talks on main
     *                                                stages, where that applies
     * @param \DateTimeImmutable|null $now            the current time, for the now and upcoming views
     * @param \DateTimeImmutable|null $seenAt         when the user last reviewed the new talks
     */
    public function build(Conference $conference, User $user, ScheduleFilter $filter, bool $mainStagesOnly = true, ?\DateTimeImmutable $now = null, ?\DateTimeImmutable $seenAt = null): ScheduleView
    {
        $marks = $this->marks->findByUserAndConference($user, $conference);
        $watches = $this->watches->findByUserAndConference($user, $conference);
        $tags = $this->tags->findLabelsByUserAndConference($user, $conference);
        $comments = $this->comments->countByUserAndConference($user, $conference);
        $fellows = $this->memberships->findFellowMembers($user, $conference);
        $groupMarks = $this->marks->findSharedByConference(array_map(static fn (User $fellow): Uuid => $fellow->getId(), $fellows), $conference);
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

        // Only conferences with main stages can be narrowed to them.
        $hasMainStages = [] !== array_filter($rooms, static fn (Room $room): bool => $room->isMainStage());
        $narrowsToMainStages = $mainStagesOnly && $hasMainStages && $filter->isMainStagesApplicable();
        // Talks without a room, among talks in rooms, have a tab of their own:
        // schedule.v2.json can have many at once, which would crowd the days.
        $hasNoRoomTab = $noRoomCount > 0 && [] !== $rooms;
        $hidesNoRoom = $hasNoRoomTab && $filter->hidesTalksWithoutRoom();

        // Rooms the user hid; talks they marked or noted something about stay, so none gets lost.
        $hiddenRooms = $this->hiddenRooms->findByUserAndConference($user, $conference);
        $isHidden = static fn (ScheduleRow $row): bool => null !== $row->talk->getRoom() && isset($hiddenRooms[$row->talk->getRoom()->getId()->toRfc4122()]) && !$row->hasUserData();
        $hidesRooms = $filter->isHiddenRoomsApplicable();

        $firstStart = [] === $rows ? null : min(array_map(static fn (ScheduleRow $row): \DateTimeImmutable => $row->talk->getStartsAt(), $rows));
        $lastEnd = [] === $rows ? null : max(array_map(static fn (ScheduleRow $row): \DateTimeImmutable => $row->talk->getEndsAt(), $rows));
        // The now view shows the running talks and those starting in the next hours.
        $windowEnd = $filter->isNow() && null !== $now ? $now->modify(\sprintf('+%d hours', $filter->hours)) : null;

        $byDay = [];
        $shown = 0;
        $nextStart = null;
        foreach ($rows as $row) {
            if (!$filter->matches($row) || ($narrowsToMainStages && true !== $row->talk->getRoom()?->isMainStage())) {
                continue;
            }
            if ($hidesRooms && $isHidden($row)) {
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
            if ($filter->isUpcoming() && (null === $now || $row->talk->getStartsAt() <= $now)) {
                continue;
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
            newCount: \count(array_filter($rows, static fn (ScheduleRow $row): bool => $row->new && !$isHidden($row))),
            seenAt: $seenAt,
            noRoomCount: $hasNoRoomTab ? $noRoomCount : 0,
            newRooms: null === $seenAt ? [] : array_values(array_filter($rooms, static fn (Room $room): bool => $room->getCreatedAt() > $seenAt && !isset($hiddenRooms[$room->getId()->toRfc4122()]))),
            groupMembers: $fellows,
            hiddenRoomIds: array_values(array_filter(array_map(static fn (Room $room): string => $room->getId()->toRfc4122(), $rooms), static fn (string $id): bool => isset($hiddenRooms[$id]))),
        );
    }
}
