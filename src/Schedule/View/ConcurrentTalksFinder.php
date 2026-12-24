<?php

namespace App\Schedule\View;

use App\Entity\MarkLevel;
use App\Entity\Room;
use App\Entity\Talk;
use App\Entity\TalkMark;
use App\Entity\User;
use App\Repository\TalkMarkRepository;
use App\Repository\TalkRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Finds what else runs during a talk.
 */
final class ConcurrentTalksFinder
{
    public function __construct(
        private readonly TalkRepository $talks,
        private readonly TalkMarkRepository $marks,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function find(Talk $talk, User $user): ConcurrentTalks
    {
        // A cancelled talk no longer takes place, so nothing conflicts with it.
        if ($talk->isCancelled()) {
            return new ConcurrentTalks();
        }

        $conference = $talk->getConference();
        $marks = $this->marks->findByUserAndConference($user, $conference);
        $rooms = $this->entityManager->getRepository(Room::class);
        $hasRooms = $rooms->count(['conference' => $conference]) > 0;

        $marked = [];
        $mainStages = [];
        $others = [];
        foreach ($this->talks->findConcurrent($talk) as $concurrent) {
            $mark = $marks[$concurrent->getId()->toRfc4122()] ?? null;
            if (null !== $mark) {
                $marked[] = $mark;
            } elseif (true === $concurrent->getRoom()?->isMainStage()) {
                $mainStages[] = $concurrent;
            } elseif (null !== $concurrent->getRoom() || !$hasRooms) {
                // As in the schedule, talks without a room stay out if others have one.
                $others[] = $concurrent;
            }
        }

        // Stable, so talks of the same level stay in schedule order.
        $order = array_flip(array_map(static fn (MarkLevel $level): string => $level->value, MarkLevel::cases()));
        usort($marked, static fn (TalkMark $a, TalkMark $b): int => $order[$a->getLevel()->value] <=> $order[$b->getLevel()->value]);

        return new ConcurrentTalks($marked, $mainStages, $others, $rooms->count(['conference' => $conference, 'mainStage' => true]) > 0);
    }
}
