<?php

namespace App\Repository;

use App\Entity\Conference;
use App\Entity\Talk;
use App\Entity\TalkChange;
use App\Entity\TalkChangeType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TalkChange>
 */
class TalkChangeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TalkChange::class);
    }

    /**
     * @return list<TalkChange> newest first
     */
    public function findByTalk(Talk $talk): array
    {
        return $this->findBy(['talk' => $talk], ['createdAt' => 'DESC']);
    }

    /**
     * The talks of a conference that an import added after the given time.
     *
     * @return list<string> talk ids
     */
    public function findCreatedTalkIdsSince(Conference $conference, \DateTimeImmutable $since): array
    {
        /** @var list<array{id: \Symfony\Component\Uid\Uuid}> $rows */
        $rows = $this->createQueryBuilder('c')
            ->select('t.id')
            ->join('c.talk', 't')
            ->where('t.conference = :conference')
            ->andWhere('c.type = :type')
            ->andWhere('c.createdAt > :since')
            ->setParameter('conference', $conference->getId(), 'uuid')
            ->setParameter('type', TalkChangeType::Created->value)
            ->setParameter('since', $since)
            ->getQuery()
            ->getResult();

        return array_values(array_unique(array_map(static fn (array $row): string => $row['id']->toRfc4122(), $rows)));
    }
}
