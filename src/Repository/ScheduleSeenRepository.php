<?php

namespace App\Repository;

use App\Entity\Conference;
use App\Entity\ScheduleSeen;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ScheduleSeen>
 */
class ScheduleSeenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ScheduleSeen::class);
    }

    /**
     * The user's record for the conference, created at $now on the first
     * visit. Callers flush.
     */
    public function findOrCreate(User $user, Conference $conference, \DateTimeImmutable $now): ScheduleSeen
    {
        $seen = $this->findOneBy(['user' => $user, 'conference' => $conference]);
        if (null === $seen) {
            $seen = new ScheduleSeen($user, $conference, $now);
            $this->getEntityManager()->persist($seen);
        }

        return $seen;
    }
}
