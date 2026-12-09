<?php

namespace App\Repository;

use App\Entity\Conference;
use App\Entity\Talk;
use App\Entity\TalkWatch;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TalkWatch>
 */
class TalkWatchRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TalkWatch::class);
    }

    public function findOneByUserAndTalk(User $user, Talk $talk): ?TalkWatch
    {
        return $this->findOneBy(['user' => $user, 'talk' => $talk]);
    }

    /**
     * @return array<string, TalkWatch> by talk id
     */
    public function findByUserAndConference(User $user, Conference $conference): array
    {
        /** @var list<TalkWatch> $watches */
        $watches = $this->createQueryBuilder('w')
            ->join('w.talk', 't')
            ->where('w.user = :user')
            ->andWhere('t.conference = :conference')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('conference', $conference->getId(), 'uuid')
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($watches as $watch) {
            $indexed[$watch->getTalk()->getId()->toRfc4122()] = $watch;
        }

        return $indexed;
    }
}
