<?php

namespace App\Repository;

use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Group>
 */
class GroupRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Group::class);
    }

    /**
     * @return list<Group>
     */
    public function findAllOrderedByName(): array
    {
        /* @var list<Group> */
        return $this->createQueryBuilder('g')
            ->orderBy('LOWER(g.name)')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Group>
     */
    public function findByUser(User $user): array
    {
        /* @var list<Group> */
        return $this->createQueryBuilder('g')
            ->join(GroupMembership::class, 'm', 'WITH', 'm.group = g')
            ->where('m.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->orderBy('LOWER(g.name)')
            ->getQuery()
            ->getResult();
    }

    /**
     * Number of members per group id.
     *
     * @return array<string, int>
     */
    public function countMembers(): array
    {
        /** @var list<array{groupId: string, members: int}> $rows */
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(m.group) AS groupId', 'COUNT(m.id) AS members')
            ->from(GroupMembership::class, 'm')
            ->groupBy('m.group')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['groupId']] = (int) $row['members'];
        }

        return $counts;
    }
}
