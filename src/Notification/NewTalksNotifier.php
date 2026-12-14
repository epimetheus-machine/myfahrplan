<?php

namespace App\Notification;

use App\Entity\NotificationType;
use App\Entity\Room;
use App\Entity\ScheduleImport;
use App\Entity\Talk;
use App\Entity\TalkChange;
use App\Entity\TalkChangeType;
use App\Entity\TalkMark;
use App\Entity\TalkTag;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Tells users who marked or tagged talks of a conference when an import
 * adds talks to it, and names the new rooms. One notification per
 * conference: further imports add to it while it is unread.
 */
final readonly class NewTalksNotifier
{
    /** Talk titles listed in a notification; the rest are counted. */
    public const int LISTED_TALKS = 5;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private Notifier $notifier,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Notifies about the talks added by an import, before the conference
     * records it as its last successful one. Callers flush.
     */
    public function notify(ScheduleImport $import): void
    {
        $now = $this->clock->now();
        // Talks already over are no news.
        $talks = array_values(array_filter($this->findCreatedTalks($import), static fn (Talk $talk): bool => $talk->getEndsAt() >= $now));
        if ([] === $talks) {
            return;
        }

        // Rooms found since the previous import are new.
        $previous = $import->getConference()->getLastSuccessfulImportAt();
        $rooms = [];
        foreach ($talks as $talk) {
            $room = $talk->getRoom();
            if (null !== $room && null !== $previous && $room->getCreatedAt() > $previous) {
                $rooms[$room->getName()] = $room;
            }
        }
        usort($rooms, static fn (Room $a, Room $b): int => [$a->getPosition(), $a->getName()] <=> [$b->getPosition(), $b->getName()]);

        $conference = $import->getConference();
        $added = [
            'talks' => array_map(static fn (Talk $talk): array => ['guid' => $talk->getGuid()->toRfc4122(), 'title' => $talk->getTitle()], $talks),
            'rooms' => array_map(static fn (Room $room): string => $room->getName(), $rooms),
        ];
        foreach ($this->findRecipients($import) as $user) {
            $this->notifier->sendOrUpdate(
                $user,
                NotificationType::NewTalks,
                'new-talks:'.$conference->getId()->toRfc4122(),
                static fn (?array $unread): array => [
                    'conference' => ['slug' => $conference->getSlug(), 'title' => $conference->getTitle()],
                    ...self::combine($added, $unread),
                ],
            );
        }
    }

    /**
     * The talks and rooms of the unread notification, if any, and the new ones.
     *
     * @param array{talks: list<array{guid: string, title: string}>, rooms: list<string>} $added
     * @param array<string, mixed>|null                                                   $unread
     *
     * @return array{talks: list<array{guid: string, title: string}>, talkCount: int, rooms: list<string>}
     */
    private static function combine(array $added, ?array $unread): array
    {
        $listed = \is_array($unread['talks'] ?? null) ? $unread['talks'] : [];
        $count = \is_int($unread['talkCount'] ?? null) ? $unread['talkCount'] : 0;
        $rooms = \is_array($unread['rooms'] ?? null) ? array_values(array_filter($unread['rooms'], 'is_string')) : [];

        $guids = array_column($listed, 'guid');
        foreach ($added['talks'] as $talk) {
            if (\in_array($talk['guid'], $guids, true)) {
                continue;
            }
            ++$count;
            if (\count($listed) < self::LISTED_TALKS) {
                $listed[] = $talk;
            }
        }

        return [
            'talks' => array_values($listed),
            'talkCount' => $count,
            'rooms' => array_values(array_unique([...$rooms, ...$added['rooms']])),
        ];
    }

    /**
     * @return list<Talk>
     */
    private function findCreatedTalks(ScheduleImport $import): array
    {
        /* @var list<Talk> */
        return $this->entityManager->createQueryBuilder()
            ->select('t', 'r')
            ->from(Talk::class, 't')
            ->leftJoin('t.room', 'r')
            ->where('t.id IN (SELECT IDENTITY(c.talk) FROM '.TalkChange::class.' c WHERE c.import = :import AND c.type = :type)')
            ->setParameter('import', $import->getId(), 'uuid')
            ->setParameter('type', TalkChangeType::Created->value)
            ->orderBy('t.startsAt', 'ASC')
            ->addOrderBy('t.title', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * The users who marked or tagged talks of the conference.
     *
     * @return list<User>
     */
    private function findRecipients(ScheduleImport $import): array
    {
        /* @var list<User> */
        return $this->entityManager->createQueryBuilder()
            ->select('u')
            ->from(User::class, 'u')
            ->where('u.id IN (SELECT IDENTITY(m.user) FROM '.TalkMark::class.' m JOIN m.talk mt WHERE mt.conference = :conference)')
            ->orWhere('u.id IN (SELECT IDENTITY(g.user) FROM '.TalkTag::class.' g JOIN g.talk gt WHERE gt.conference = :conference)')
            ->setParameter('conference', $import->getConference()->getId(), 'uuid')
            ->getQuery()
            ->getResult();
    }
}
