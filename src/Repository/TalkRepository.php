<?php

namespace App\Repository;

use App\Entity\Conference;
use App\Entity\SpeakerIdentity;
use App\Entity\Talk;
use App\Entity\TalkPerson;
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

    /**
     * The other scheduled talks of the conference that overlap with a talk, in
     * schedule order. Talks that end when it starts, or start when it ends, don't.
     *
     * @return list<Talk>
     */
    public function findConcurrent(Talk $talk): array
    {
        /** @var list<Talk> $talks */
        $talks = $this->createQueryBuilder('t')
            ->leftJoin('t.room', 'r')->addSelect('r')
            ->where('t.conference = :conference')
            ->andWhere('t.id <> :talk')
            ->andWhere('t.state = :state')
            ->andWhere('t.startsAt < :end')
            ->andWhere("DATE_ADD(t.startsAt, t.durationMinutes, 'MINUTE') > :start")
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

        return $talks;
    }

    /**
     * The conference's talks with one of these guids or pretalx codes, in
     * order of their start.
     *
     * @param list<string> $guids
     * @param list<string> $codes
     *
     * @return list<Talk>
     */
    public function findByConferenceAndReferences(Conference $conference, array $guids, array $codes): array
    {
        if ([] === $guids && [] === $codes) {
            return [];
        }

        $qb = $this->createQueryBuilder('t')
            ->leftJoin('t.room', 'r')->addSelect('r')
            ->where('t.conference = :conference')
            ->setParameter('conference', $conference->getId(), 'uuid')
            ->orderBy('t.startsAt', 'ASC')
            ->addOrderBy('r.position', 'ASC')
            ->addOrderBy('t.title', 'ASC');
        $or = $qb->expr()->orX();
        if ([] !== $guids) {
            $or->add('t.guid IN (:guids)');
            $qb->setParameter('guids', $guids);
        }
        if ([] !== $codes) {
            $or->add('t.code IN (:codes)');
            $qb->setParameter('codes', $codes);
        }

        /** @var list<Talk> $talks */
        $talks = $qb->andWhere($or)->getQuery()->getResult();

        return $talks;
    }

    /**
     * The talks of a speaker across conferences, with all their persons,
     * newest conference first.
     *
     * @return list<Talk>
     */
    public function findBySpeakerIdentity(SpeakerIdentity $identity): array
    {
        /* @var list<Talk> */
        return $this->createQueryBuilder('t')
            ->addSelect('c', 'r', 'tp', 'p')
            ->join('t.conference', 'c')
            ->leftJoin('t.room', 'r')
            ->leftJoin('t.persons', 'tp')
            ->leftJoin('tp.person', 'p')
            // A subquery, so that the persons collections stay complete.
            ->where('t.id IN (SELECT IDENTITY(stp.talk) FROM '.TalkPerson::class.' stp JOIN stp.person sp WHERE sp.speakerIdentity = :identity)')
            ->setParameter('identity', $identity->getId(), 'uuid')
            ->orderBy('c.startDate', 'DESC')
            ->addOrderBy('c.createdAt', 'DESC')
            ->addOrderBy('t.startsAt', 'ASC')
            ->getQuery()
            ->getResult();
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
