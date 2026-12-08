<?php

namespace App\Repository;

use App\Entity\SpeakerIdentity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SpeakerIdentity>
 */
class SpeakerIdentityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SpeakerIdentity::class);
    }

    /**
     * Other identities with the same normalized name.
     *
     * @return list<SpeakerIdentity>
     */
    public function findSameName(SpeakerIdentity $identity): array
    {
        if ('' === $identity->getNormalizedName()) {
            return [];
        }

        /* @var list<SpeakerIdentity> */
        return $this->createQueryBuilder('i')
            ->where('i.normalizedName = :name')
            ->andWhere('i.id != :id')
            ->setParameter('name', $identity->getNormalizedName())
            ->setParameter('id', $identity->getId(), 'uuid')
            ->orderBy('i.createdAt')
            ->getQuery()
            ->getResult();
    }

    /**
     * Speakers whose name contains the query, ignoring case and accents.
     *
     * @return list<SpeakerIdentity>
     */
    public function search(string $query, int $limit = 50): array
    {
        $normalized = SpeakerIdentity::normalizeName($query);
        if ('' === $normalized) {
            return [];
        }

        /* @var list<SpeakerIdentity> */
        return $this->createQueryBuilder('i')
            ->where('i.normalizedName LIKE :query')
            ->setParameter('query', '%'.addcslashes($normalized, '%_\\').'%')
            ->orderBy('i.normalizedName')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
