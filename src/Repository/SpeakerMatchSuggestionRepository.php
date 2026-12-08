<?php

namespace App\Repository;

use App\Entity\ConferencePerson;
use App\Entity\SpeakerIdentity;
use App\Entity\SpeakerMatchSuggestion;
use App\Entity\SuggestionStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SpeakerMatchSuggestion>
 */
class SpeakerMatchSuggestionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SpeakerMatchSuggestion::class);
    }

    public function exists(ConferencePerson $person, SpeakerIdentity $identity): bool
    {
        return null !== $this->findOneBy(['conferencePerson' => $person, 'speakerIdentity' => $identity]);
    }

    /**
     * @return list<SpeakerMatchSuggestion> oldest first
     */
    public function findPending(): array
    {
        /* @var list<SpeakerMatchSuggestion> */
        return $this->createQueryBuilder('s')
            ->addSelect('p', 'c', 'i')
            ->join('s.conferencePerson', 'p')
            ->join('p.conference', 'c')
            ->join('s.speakerIdentity', 'i')
            ->where('s.status = :status')
            ->setParameter('status', SuggestionStatus::Pending->value)
            ->orderBy('s.createdAt')
            ->addOrderBy('s.id')
            ->getQuery()
            ->getResult();
    }

    public function countPending(): int
    {
        return $this->count(['status' => SuggestionStatus::Pending]);
    }

    /**
     * @return list<SpeakerMatchSuggestion>
     */
    public function findPendingInvolving(SpeakerIdentity $identity): array
    {
        /* @var list<SpeakerMatchSuggestion> */
        return $this->createQueryBuilder('s')
            ->join('s.conferencePerson', 'p')
            ->where('s.status = :status')
            ->andWhere('s.speakerIdentity = :identity OR p.speakerIdentity = :identity')
            ->setParameter('status', SuggestionStatus::Pending->value)
            ->setParameter('identity', $identity->getId(), 'uuid')
            ->getQuery()
            ->getResult();
    }
}
