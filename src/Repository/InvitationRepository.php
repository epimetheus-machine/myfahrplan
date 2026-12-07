<?php

namespace App\Repository;

use App\Entity\Invitation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Invitation>
 */
class InvitationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invitation::class);
    }

    public function findOneByTokenHash(string $tokenHash): ?Invitation
    {
        return $this->findOneBy(['tokenHash' => $tokenHash]);
    }

    /**
     * @return list<Invitation>
     */
    public function findLatest(int $limit = 100): array
    {
        /** @var list<Invitation> $invitations */
        $invitations = $this->createQueryBuilder('i')
            ->leftJoin('i.createdBy', 'c')->addSelect('c')
            ->leftJoin('i.usedBy', 'u')->addSelect('u')
            ->orderBy('i.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $invitations;
    }
}
