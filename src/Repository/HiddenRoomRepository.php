<?php

namespace App\Repository;

use App\Entity\Conference;
use App\Entity\HiddenRoom;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<HiddenRoom>
 */
class HiddenRoomRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HiddenRoom::class);
    }

    /**
     * @return array<string, HiddenRoom> by room id
     */
    public function findByUserAndConference(User $user, Conference $conference): array
    {
        /** @var list<HiddenRoom> $hiddenRooms */
        $hiddenRooms = $this->createQueryBuilder('h')
            ->join('h.room', 'r')
            ->where('h.user = :user')
            ->andWhere('r.conference = :conference')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('conference', $conference->getId(), 'uuid')
            ->getQuery()
            ->getResult();

        $byRoom = [];
        foreach ($hiddenRooms as $hiddenRoom) {
            $byRoom[$hiddenRoom->getRoom()->getId()->toRfc4122()] = $hiddenRoom;
        }

        return $byRoom;
    }
}
