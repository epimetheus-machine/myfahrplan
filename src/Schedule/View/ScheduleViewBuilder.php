<?php

namespace App\Schedule\View;

use App\Entity\Conference;
use App\Entity\ConferencePerson;
use App\Entity\Room;
use App\Entity\User;
use App\Repository\GroupMembershipRepository;
use App\Repository\SpeakerFavoriteRepository;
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
    ) {
    }

    /**
     * @param string|null $today      Y-m-d in the conference's time zone: if the
     *                                conference has talks that day, the filter
     *                                defaults to it
     * @param bool        $mainStages the main stages choice, unless the
     *                                filter has one: the user's last one, or
     *                                the default
     */
    public function build(Conference $conference, User $user, ScheduleFilter $filter, ?string $today = null, bool $mainStages = true): ScheduleView
    {
        $marks = $this->marks->findByUserAndConference($user, $conference);
        $watches = $this->watches->findByUserAndConference($user, $conference);
        $tags = $this->tags->findLabelsByUserAndConference($user, $conference);
        $comments = $this->comments->countByUserAndConference($user, $conference);
        $fellows = $this->memberships->findFellowMemberIds($user, $conference);
        $groupMarks = $this->marks->findSharedByConference($fellows, $conference);
        $favoriteIds = $this->favorites->findIdentityIdsByUser($user);

        $rows = [];
        $days = [];
        $rooms = [];
        $tracks = [];
        foreach ($this->talks->findForSchedule($conference) as $talk) {
            $id = $talk->getId()->toRfc4122();
            $favoriteSpeaker = [] !== array_filter($talk->getPersons(), static fn (ConferencePerson $person): bool => \in_array($person->getSpeakerIdentity()?->getId()->toRfc4122(), $favoriteIds, true));
            $row = new ScheduleRow($talk, $marks[$id] ?? null, $tags[$id] ?? [], $comments[$id] ?? 0, $groupMarks[$id] ?? [], $favoriteSpeaker, $watches[$id] ?? null);

            // Cancelled talks only matter to users who stored something about them.
            if ($talk->isCancelled() && !$row->hasUserData()) {
                continue;
            }

            $rows[] = $row;
            $days[$talk->getDay()->format('Y-m-d')] = $talk->getDay();
            if (null !== $room = $talk->getRoom()) {
                $rooms[$room->getId()->toRfc4122()] = $room;
            }
            if (null !== $track = $talk->getTrack()) {
                $tracks[$track] = $track;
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

        $byDay = [];
        $shown = 0;
        foreach ($rows as $row) {
            if ($this->matches($row, $filter) && (!$mainStagesOnly || true === $row->talk->getRoom()?->isMainStage())) {
                $byDay[$row->talk->getDay()->format('Y-m-d')][] = $row;
                ++$shown;
            }
        }

        ksort($byDay);
        ksort($days);
        usort($rooms, static fn (Room $a, Room $b): int => [$a->getPosition(), $a->getName()] <=> [$b->getPosition(), $b->getName()]);
        natcasesort($tracks);

        return new ScheduleView(
            filter: $filter,
            days: array_map(static fn (string $day, array $dayRows): ScheduleDay => new ScheduleDay($days[$day], $dayRows), array_keys($byDay), array_values($byDay)),
            shownCount: $shown,
            totalCount: \count($rows),
            allDays: array_values($days),
            rooms: $rooms,
            tracks: array_values($tracks),
            tags: $this->tags->findLabelsByUser($user, $conference),
            inGroup: $this->memberships->isInGroupFor($user, $conference),
            favoriteSpeakerIds: $favoriteIds,
            hasMainStages: $hasMainStages,
        );
    }

    private function matches(ScheduleRow $row, ScheduleFilter $filter): bool
    {
        $talk = $row->talk;

        if (null !== $filter->day && $talk->getDay()->format('Y-m-d') !== $filter->day) {
            return false;
        }
        if (null !== $filter->room && $talk->getRoom()?->getId()->toRfc4122() !== $filter->room) {
            return false;
        }
        if (null !== $filter->track && $talk->getTrack() !== $filter->track) {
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
                ...array_map(static fn (ConferencePerson $person): string => $person->getName(), $talk->getPersons()),
            ]);

            return false !== mb_stripos($haystack, $filter->query);
        }

        return true;
    }
}
