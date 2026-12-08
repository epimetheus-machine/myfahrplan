<?php

namespace App\Repository;

use App\Entity\Conference;
use App\Entity\Talk;
use App\Entity\TalkComment;
use App\Entity\User;
use App\Entity\Visibility;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<TalkComment>
 */
class TalkCommentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TalkComment::class);
    }

    /**
     * The comments on a talk that the user can see: their own, and those that
     * their fellow group members shared with their groups.
     *
     * @param list<Uuid> $fellows the user's fellow group members
     *
     * @return list<TalkComment>
     */
    public function findVisibleOnTalk(User $user, Talk $talk, array $fellows = []): array
    {
        $queryBuilder = $this->createQueryBuilder('c')
            ->addSelect('u')
            ->join('c.user', 'u')
            ->where('c.talk = :talk')
            ->setParameter('talk', $talk->getId(), 'uuid')
            ->setParameter('user', $user->getId(), 'uuid')
            ->orderBy('c.createdAt', 'ASC')
            ->addOrderBy('c.id', 'ASC');

        if ([] === $fellows) {
            $queryBuilder->andWhere('c.user = :user');
        } else {
            $queryBuilder->andWhere('c.user = :user OR (c.user IN (:fellows) AND c.visibility = :visibility)')
                ->setParameter('fellows', array_map(static fn (Uuid $id): string => $id->toRfc4122(), $fellows))
                ->setParameter('visibility', Visibility::Groups->value);
        }

        /* @var list<TalkComment> */
        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * Number of the user's comments per talk id.
     *
     * @return array<string, int>
     */
    public function countByUserAndConference(User $user, Conference $conference): array
    {
        /** @var list<array{talk: string, comments: int}> $rows */
        $rows = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.talk) AS talk', 'COUNT(c.id) AS comments')
            ->join('c.talk', 't')
            ->where('c.user = :user')
            ->andWhere('t.conference = :conference')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('conference', $conference->getId(), 'uuid')
            ->groupBy('c.talk')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['talk']] = (int) $row['comments'];
        }

        return $counts;
    }
}
