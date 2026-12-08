<?php

namespace App\Repository;

use App\Entity\SpeakerFavorite;
use App\Entity\SpeakerIdentity;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<SpeakerFavorite>
 */
class SpeakerFavoriteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SpeakerFavorite::class);
    }

    public function findOneByUserAndIdentity(User $user, SpeakerIdentity $identity): ?SpeakerFavorite
    {
        return $this->findOneBy(['user' => $user, 'speakerIdentity' => $identity]);
    }

    /**
     * @return list<string> ids of the user's favorite speaker identities
     */
    public function findIdentityIdsByUser(User $user): array
    {
        /** @var list<Uuid|string> $ids */
        $ids = $this->createQueryBuilder('f')
            ->select('IDENTITY(f.speakerIdentity)')
            ->where('f.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(static fn (Uuid|string $id): string => $id instanceof Uuid ? $id->toRfc4122() : $id, $ids);
    }

    /**
     * @return list<SpeakerIdentity> ordered by name
     */
    public function findIdentitiesByUser(User $user): array
    {
        /* @var list<SpeakerIdentity> */
        return $this->getEntityManager()->createQueryBuilder()
            ->select('i')
            ->from(SpeakerIdentity::class, 'i')
            ->join(SpeakerFavorite::class, 'f', 'WITH', 'f.speakerIdentity = i')
            ->where('f.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->orderBy('i.normalizedName')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<SpeakerFavorite>
     */
    public function findBySpeakerIdentity(SpeakerIdentity $identity): array
    {
        return $this->findBy(['speakerIdentity' => $identity]);
    }
}
