<?php

namespace App\Repository;

use App\Entity\Conference;
use App\Entity\Talk;
use App\Entity\TalkComment;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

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
     * The comments on a talk that the user can see: for now only their own.
     *
     * @return list<TalkComment>
     */
    public function findVisibleOnTalk(User $user, Talk $talk): array
    {
        /** @var list<TalkComment> $comments */
        $comments = $this->createQueryBuilder('c')
            ->where('c.user = :user')
            ->andWhere('c.talk = :talk')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('talk', $talk->getId(), 'uuid')
            ->orderBy('c.createdAt', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $comments;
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
