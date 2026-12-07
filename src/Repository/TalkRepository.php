<?php

namespace App\Repository;

use App\Entity\Conference;
use App\Entity\Talk;
use App\Entity\TalkState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Talk>
 */
class TalkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Talk::class);
    }

    /**
     * All talks of a conference with their persons, indexed by guid.
     *
     * @return array<string, Talk>
     */
    public function findByConferenceIndexedByGuid(Conference $conference): array
    {
        /** @var list<Talk> $talks */
        $talks = $this->createQueryBuilder('t')
            ->leftJoin('t.persons', 'tp')->addSelect('tp')
            ->leftJoin('tp.person', 'p')->addSelect('p')
            ->leftJoin('t.room', 'r')->addSelect('r')
            ->where('t.conference = :conference')
            ->setParameter('conference', $conference->getId(), 'uuid')
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($talks as $talk) {
            $indexed[$talk->getGuid()->toRfc4122()] = $talk;
        }

        return $indexed;
    }

    /**
     * All talks of a conference with rooms and persons, in schedule order.
     *
     * @return list<Talk>
     */
    public function findForSchedule(Conference $conference): array
    {
        /** @var list<Talk> $talks */
        $talks = $this->createQueryBuilder('t')
            ->leftJoin('t.room', 'r')->addSelect('r')
            ->leftJoin('t.persons', 'tp')->addSelect('tp')
            ->leftJoin('tp.person', 'p')->addSelect('p')
            ->where('t.conference = :conference')
            ->setParameter('conference', $conference->getId(), 'uuid')
            ->orderBy('t.startsAt', 'ASC')
            ->addOrderBy('r.position', 'ASC')
            ->addOrderBy('t.title', 'ASC')
            ->getQuery()
            ->getResult();

        return $talks;
    }

    public function findOneByConferenceAndGuid(Conference $conference, string $guid): ?Talk
    {
        if (!Uuid::isValid($guid)) {
            return null;
        }

        return $this->findOneBy(['conference' => $conference, 'guid' => Uuid::fromString($guid)]);
    }

    /**
     * Number of scheduled talks per conference id.
     *
     * @return array<string, int>
     */
    public function countScheduledByConference(): array
    {
        /** @var list<array{conference: string, talks: int}> $rows */
        $rows = $this->createQueryBuilder('t')
            ->select('IDENTITY(t.conference) AS conference', 'COUNT(t.id) AS talks')
            ->where('t.state = :state')
            ->setParameter('state', TalkState::Scheduled)
            ->groupBy('t.conference')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['conference']] = (int) $row['talks'];
        }

        return $counts;
    }
}
