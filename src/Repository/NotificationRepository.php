<?php

namespace App\Repository;

use App\Entity\Notification;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Notification>
 */
final class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    /**
     * @return list<Notification> newest first
     */
    public function findLatestByUser(User $user, int $limit = 100): array
    {
        /* @var list<Notification> */
        return $this->createQueryBuilder('n')
            ->andWhere('n.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->orderBy('n.createdAt', 'DESC')
            ->addOrderBy('n.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countUnread(User $user): int
    {
        return (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->andWhere('n.user = :user')
            ->andWhere('n.readAt IS NULL')
            ->setParameter('user', $user->getId(), 'uuid')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function markAllRead(User $user, \DateTimeImmutable $now): void
    {
        $this->getEntityManager()->createQuery('UPDATE '.Notification::class.' n SET n.readAt = :now WHERE n.user = :user AND n.readAt IS NULL')
            ->setParameter('now', $now)
            ->setParameter('user', $user->getId(), 'uuid')
            ->execute();
    }

    public function findUnreadBySubject(User $user, string $subject): ?Notification
    {
        return $this->findOneBy(['user' => $user, 'subject' => $subject, 'readAt' => null], ['createdAt' => 'DESC']);
    }

    public function existsBySubject(User $user, string $subject): bool
    {
        return null !== $this->findOneBy(['user' => $user, 'subject' => $subject]);
    }

    /**
     * Notifications not yet handed to the other channels, oldest first.
     *
     * @return list<Notification>
     */
    public function findUndelivered(User $user, \DateTimeImmutable $since): array
    {
        /* @var list<Notification> */
        return $this->createQueryBuilder('n')
            ->andWhere('n.user = :user')
            ->andWhere('n.deliveredAt IS NULL')
            ->andWhere('n.createdAt >= :since')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('since', $since)
            ->orderBy('n.createdAt')
            ->addOrderBy('n.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return int the number of deleted notifications
     */
    public function deleteReadBefore(\DateTimeImmutable $before): int
    {
        return (int) $this->getEntityManager()->createQuery('DELETE FROM '.Notification::class.' n WHERE n.readAt IS NOT NULL AND n.createdAt < :before')
            ->setParameter('before', $before)
            ->execute();
    }
}
