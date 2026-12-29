<?php

namespace App\Repository;

use App\Entity\Conference;
use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<GroupMembership>
 */
class GroupMembershipRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GroupMembership::class);
    }

    public function findOneByGroupAndUser(Group $group, User $user): ?GroupMembership
    {
        return $this->findOneBy(['group' => $group, 'user' => $user]);
    }

    /**
     * Whether the user is in a group for the conference, i.e. whether sharing
     * marks and comments there reaches anyone.
     */
    public function isInGroupFor(User $user, Conference $conference): bool
    {
        return (bool) $this->createQueryBuilder('m')
            ->select('1')
            ->join('m.group', 'g')
            ->join('g.conferences', 'c')
            ->where('m.user = :user')
            ->andWhere('c = :conference')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('conference', $conference->getId(), 'uuid')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<GroupMembership> with users, ordered by name
     */
    public function findByGroup(Group $group): array
    {
        /* @var list<GroupMembership> */
        return $this->createQueryBuilder('m')
            ->addSelect('u')
            ->join('m.user', 'u')
            ->where('m.group = :group')
            ->setParameter('group', $group->getId(), 'uuid')
            ->orderBy('LOWER(u.displayName)')
            ->getQuery()
            ->getResult();
    }

    /**
     * The other users who share a group for the conference with the user:
     * there, they see what the user shares with "groups", and the other way
     * round.
     *
     * @return list<Uuid>
     */
    public function findFellowMemberIds(User $user, Conference $conference): array
    {
        /** @var list<Uuid|string> $ids */
        $ids = $this->createQueryBuilder('m')
            ->select('DISTINCT IDENTITY(other.user)')
            ->join('m.group', 'g')
            ->join('g.conferences', 'c')
            ->join(GroupMembership::class, 'other', 'WITH', 'other.group = m.group')
            ->where('m.user = :user')
            ->andWhere('c = :conference')
            ->andWhere('other.user != :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('conference', $conference->getId(), 'uuid')
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(static fn (Uuid|string $id): Uuid => $id instanceof Uuid ? $id : Uuid::fromString($id), $ids);
    }

    /**
     * The users of findFellowMemberIds(), ordered by name.
     *
     * @return list<User>
     */
    public function findFellowMembers(User $user, Conference $conference): array
    {
        $ids = $this->findFellowMemberIds($user, $conference);
        if ([] === $ids) {
            return [];
        }

        /* @var list<User> */
        return $this->getEntityManager()->createQueryBuilder()
            ->select('u')
            ->from(User::class, 'u')
            ->where('u.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Uuid $id): string => $id->toRfc4122(), $ids))
            ->orderBy('LOWER(u.displayName)')
            ->addOrderBy('u.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Whether two users are members of the same group, for any conference.
     */
    public function shareGroup(User $user, User $other): bool
    {
        return (bool) $this->createQueryBuilder('m')
            ->select('1')
            ->join(GroupMembership::class, 'other', 'WITH', 'other.group = m.group')
            ->where('m.user = :user')
            ->andWhere('other.user = :other')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('other', $other->getId(), 'uuid')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Group names per user id, for the admin's user list.
     *
     * @return array<string, list<string>>
     */
    public function findGroupNamesByUser(): array
    {
        /** @var list<array{user: string, name: string}> $rows */
        $rows = $this->createQueryBuilder('m')
            ->select('IDENTITY(m.user) AS user', 'g.name')
            ->join('m.group', 'g')
            ->orderBy('LOWER(g.name)')
            ->getQuery()
            ->getArrayResult();

        $names = [];
        foreach ($rows as $row) {
            $names[(string) $row['user']][] = (string) $row['name'];
        }

        return $names;
    }
}
