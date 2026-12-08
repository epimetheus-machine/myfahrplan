<?php

namespace App\Repository;

use App\Entity\Conference;
use App\Entity\ConferencePerson;
use App\Entity\SpeakerIdentity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ConferencePerson>
 */
class ConferencePersonRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ConferencePerson::class);
    }

    /**
     * @return list<ConferencePerson>
     */
    public function findUnlinked(?Conference $conference = null): array
    {
        $queryBuilder = $this->createQueryBuilder('p')
            ->addSelect('c')
            ->join('p.conference', 'c')
            ->where('p.speakerIdentity IS NULL')
            ->orderBy('c.createdAt')
            ->addOrderBy('p.id');

        if (null !== $conference) {
            $queryBuilder->andWhere('p.conference = :conference')->setParameter('conference', $conference->getId(), 'uuid');
        }

        /* @var list<ConferencePerson> */
        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * Linked persons of other conferences with this person guid.
     *
     * @return list<ConferencePerson>
     */
    public function findLinkedByGuid(string $guid, Conference $except): array
    {
        return $this->findLinked('p.guid = :value', $guid, $except);
    }

    /**
     * Linked persons of other conferences with this person ID; the caller
     * checks that the schedules come from the same source.
     *
     * @return list<ConferencePerson>
     */
    public function findLinkedBySourceId(string $sourceId, Conference $except): array
    {
        return $this->findLinked('p.sourceId = :value', $sourceId, $except);
    }

    /**
     * @return list<ConferencePerson> with conferences, newest conference first
     */
    public function findBySpeakerIdentity(SpeakerIdentity $identity): array
    {
        /* @var list<ConferencePerson> */
        return $this->createQueryBuilder('p')
            ->addSelect('c')
            ->join('p.conference', 'c')
            ->where('p.speakerIdentity = :identity')
            ->setParameter('identity', $identity->getId(), 'uuid')
            ->orderBy('c.startDate', 'DESC')
            ->addOrderBy('c.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<ConferencePerson>
     */
    private function findLinked(string $condition, string $value, Conference $except): array
    {
        /* @var list<ConferencePerson> */
        return $this->createQueryBuilder('p')
            ->addSelect('c', 'i')
            ->join('p.conference', 'c')
            ->join('p.speakerIdentity', 'i')
            ->where($condition)
            ->andWhere('p.conference != :except')
            ->setParameter('value', $value)
            ->setParameter('except', $except->getId(), 'uuid')
            ->orderBy('c.createdAt')
            ->getQuery()
            ->getResult();
    }
}
