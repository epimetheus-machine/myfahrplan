<?php

namespace App\Repository;

use App\Entity\Conference;
use App\Entity\MarkLevel;
use App\Entity\Talk;
use App\Entity\TalkMark;
use App\Entity\TalkState;
use App\Entity\User;
use App\Entity\Visibility;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<TalkMark>
 */
class TalkMarkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TalkMark::class);
    }

    public function findOneByUserAndTalk(User $user, Talk $talk): ?TalkMark
    {
        return $this->findOneBy(['user' => $user, 'talk' => $talk]);
    }

    /**
     * @return array<string, TalkMark> by talk id
     */
    public function findByUserAndConference(User $user, Conference $conference): array
    {
        /** @var list<TalkMark> $marks */
        $marks = $this->createQueryBuilder('m')
            ->join('m.talk', 't')
            ->where('m.user = :user')
            ->andWhere('t.conference = :conference')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('conference', $conference->getId(), 'uuid')
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($marks as $mark) {
            $indexed[$mark->getTalk()->getId()->toRfc4122()] = $mark;
        }

        return $indexed;
    }

    /**
     * The user's marks on other scheduled talks of the conference that overlap
     * with a talk, in schedule order. Talks that end when it starts, or start
     * when it ends, don't; nothing overlaps with a cancelled talk.
     *
     * @return list<TalkMark>
     */
    public function findOverlapping(User $user, Talk $talk): array
    {
        if ($talk->isCancelled()) {
            return [];
        }

        /** @var list<TalkMark> $marks */
        $marks = $this->createQueryBuilder('m')
            ->join('m.talk', 't')->addSelect('t')
            ->leftJoin('t.room', 'r')->addSelect('r')
            ->where('m.user = :user')
            ->andWhere('t.conference = :conference')
            ->andWhere('t.id <> :talk')
            ->andWhere('t.state = :state')
            ->andWhere('t.startsAt < :end')
            ->andWhere("DATE_ADD(t.startsAt, t.durationMinutes, 'MINUTE') > :start")
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('conference', $talk->getConference()->getId(), 'uuid')
            ->setParameter('talk', $talk->getId(), 'uuid')
            ->setParameter('state', TalkState::Scheduled)
            ->setParameter('start', $talk->getStartsAt(), 'datetimetz_immutable')
            ->setParameter('end', $talk->getEndsAt(), 'datetimetz_immutable')
            ->orderBy('t.startsAt', 'ASC')
            ->addOrderBy('r.position', 'ASC')
            ->addOrderBy('t.title', 'ASC')
            ->getQuery()
            ->getResult();

        return $marks;
    }

    /**
     * @return array{total: int, shared: int}
     */
    public function countByUser(User $user): array
    {
        /** @var array{total: int|string, shared: int|string|null} $counts */
        $counts = $this->createQueryBuilder('m')
            ->select('COUNT(m.id) AS total', 'SUM(CASE WHEN m.visibility = :groups THEN 1 ELSE 0 END) AS shared')
            ->where('m.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('groups', Visibility::Groups->value)
            ->getQuery()
            ->getSingleResult();

        return ['total' => (int) $counts['total'], 'shared' => (int) $counts['shared']];
    }

    /**
     * Gives all of a user's marks this visibility.
     *
     * @return int the number of marks changed
     */
    public function setVisibilityOfAll(User $user, Visibility $visibility, \DateTimeImmutable $now): int
    {
        /** @var int $changed */
        $changed = $this->getEntityManager()->createQuery(
            'UPDATE '.TalkMark::class.' m SET m.visibility = :visibility, m.updatedAt = :now WHERE m.user = :user AND m.visibility <> :visibility'
        )
            ->setParameter('visibility', $visibility->value)
            ->setParameter('now', $now, 'datetime_immutable')
            ->setParameter('user', $user->getId(), 'uuid')
            ->execute();

        return $changed;
    }

    /**
     * The marks on a talk that these users shared with their groups, ordered
     * by level and name.
     *
     * @param list<Uuid> $authors the viewer's fellow group members
     *
     * @return list<TalkMark>
     */
    public function findSharedOnTalk(array $authors, Talk $talk): array
    {
        if ([] === $authors) {
            return [];
        }

        /** @var list<TalkMark> $marks */
        $marks = $this->sharedQuery($authors)
            ->andWhere('m.talk = :talk')
            ->setParameter('talk', $talk->getId(), 'uuid')
            ->getQuery()
            ->getResult();

        return self::sortByLevelAndName($marks);
    }

    /**
     * The marks these users shared with their groups, by talk id.
     *
     * @param list<Uuid> $authors the viewer's fellow group members
     *
     * @return array<string, list<TalkMark>>
     */
    public function findSharedByConference(array $authors, Conference $conference): array
    {
        if ([] === $authors) {
            return [];
        }

        /** @var list<TalkMark> $marks */
        $marks = $this->sharedQuery($authors)
            ->join('m.talk', 't')
            ->andWhere('t.conference = :conference')
            ->setParameter('conference', $conference->getId(), 'uuid')
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach (self::sortByLevelAndName($marks) as $mark) {
            $indexed[$mark->getTalk()->getId()->toRfc4122()][] = $mark;
        }

        return $indexed;
    }

    /**
     * Number of marked talks per conference id.
     *
     * @return array<string, int>
     */
    public function countByUserPerConference(User $user): array
    {
        /** @var list<array{conference: string, marks: int}> $rows */
        $rows = $this->createQueryBuilder('m')
            ->select('IDENTITY(t.conference) AS conference', 'COUNT(m.id) AS marks')
            ->join('m.talk', 't')
            ->where('m.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->groupBy('t.conference')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['conference']] = (int) $row['marks'];
        }

        return $counts;
    }

    /**
     * The user's marks with the given levels, with talk, room, conference and
     * persons loaded, ordered by start time.
     *
     * @param list<MarkLevel> $levels
     * @param list<string>    $conferenceSlugs empty for all conferences
     *
     * @return list<TalkMark>
     */
    public function findForCalendar(User $user, array $levels, array $conferenceSlugs = []): array
    {
        $queryBuilder = $this->createQueryBuilder('m')
            ->addSelect('t', 'c', 'r', 'tp', 'p')
            ->join('m.talk', 't')
            ->join('t.conference', 'c')
            ->leftJoin('t.room', 'r')
            ->leftJoin('t.persons', 'tp')
            ->leftJoin('tp.person', 'p')
            ->where('m.user = :user')
            ->andWhere('m.level IN (:levels)')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('levels', array_map(static fn (MarkLevel $level): string => $level->value, $levels))
            ->orderBy('t.startsAt')
            ->addOrderBy('t.id');

        if ([] !== $conferenceSlugs) {
            $queryBuilder->andWhere('c.slug IN (:slugs)')->setParameter('slugs', $conferenceSlugs);
        }

        /* @var list<TalkMark> */
        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * @param list<Talk>      $talks
     * @param list<MarkLevel> $levels
     *
     * @return list<TalkMark> with their users
     */
    public function findByTalksAndLevels(array $talks, array $levels): array
    {
        if ([] === $talks) {
            return [];
        }

        /* @var list<TalkMark> */
        return $this->createQueryBuilder('m')
            ->addSelect('u')
            ->join('m.user', 'u')
            ->where('m.talk IN (:talks)')
            ->andWhere('m.level IN (:levels)')
            ->setParameter('talks', array_map(static fn (Talk $talk): string => $talk->getId()->toRfc4122(), $talks))
            ->setParameter('levels', array_map(static fn (MarkLevel $level): string => $level->value, $levels))
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<Uuid> $authors
     */
    private function sharedQuery(array $authors): QueryBuilder
    {
        return $this->createQueryBuilder('m')
            ->addSelect('u')
            ->join('m.user', 'u')
            ->where('m.user IN (:authors)')
            ->andWhere('m.visibility = :visibility')
            ->setParameter('authors', array_map(static fn (Uuid $id): string => $id->toRfc4122(), $authors))
            ->setParameter('visibility', Visibility::Groups->value);
    }

    /**
     * @param list<TalkMark> $marks
     *
     * @return list<TalkMark>
     */
    private static function sortByLevelAndName(array $marks): array
    {
        $order = array_flip(array_map(static fn (MarkLevel $level): string => $level->value, MarkLevel::cases()));
        usort($marks, static fn (TalkMark $a, TalkMark $b): int => [$order[$a->getLevel()->value], mb_strtolower($a->getUser()->getDisplayName())] <=> [$order[$b->getLevel()->value], mb_strtolower($b->getUser()->getDisplayName())]);

        return $marks;
    }
}
