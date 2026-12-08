<?php

namespace App\Repository;

use App\Entity\Conference;
use App\Entity\MarkLevel;
use App\Entity\Talk;
use App\Entity\TalkMark;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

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
}
