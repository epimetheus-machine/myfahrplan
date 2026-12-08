<?php

namespace App\Repository;

use App\Entity\Conference;
use App\Entity\Talk;
use App\Entity\TalkTag;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TalkTag>
 */
class TalkTagRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TalkTag::class);
    }

    /**
     * @return list<string>
     */
    public function findLabelsByUserAndTalk(User $user, Talk $talk): array
    {
        return $this->labels($this->createQueryBuilder('tag')
            ->select('tag.label')
            ->where('tag.user = :user')
            ->andWhere('tag.talk = :talk')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('talk', $talk->getId(), 'uuid')
            ->orderBy('LOWER(tag.label)')
            ->getQuery()
            ->getSingleColumnResult());
    }

    /**
     * All labels the user has used, for suggestions and filters.
     *
     * @return list<string>
     */
    public function findLabelsByUser(User $user, ?Conference $conference = null): array
    {
        $queryBuilder = $this->createQueryBuilder('tag')
            ->select('DISTINCT tag.label, LOWER(tag.label) AS HIDDEN sortLabel')
            ->where('tag.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->orderBy('sortLabel');

        if (null !== $conference) {
            $queryBuilder->join('tag.talk', 't')
                ->andWhere('t.conference = :conference')
                ->setParameter('conference', $conference->getId(), 'uuid');
        }

        return $this->labels($queryBuilder->getQuery()->getSingleColumnResult());
    }

    /**
     * @param Conference|null $conference null for all conferences
     *
     * @return array<string, list<string>> labels by talk id
     */
    public function findLabelsByUserAndConference(User $user, ?Conference $conference): array
    {
        $queryBuilder = $this->createQueryBuilder('tag')
            ->select('IDENTITY(tag.talk) AS talk', 'tag.label')
            ->where('tag.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->orderBy('tag.label');

        if (null !== $conference) {
            $queryBuilder->join('tag.talk', 't')
                ->andWhere('t.conference = :conference')
                ->setParameter('conference', $conference->getId(), 'uuid');
        }

        /** @var list<array{talk: string, label: string}> $rows */
        $rows = $queryBuilder->getQuery()->getArrayResult();

        $labels = [];
        foreach ($rows as $row) {
            $labels[(string) $row['talk']][] = (string) $row['label'];
        }

        return $labels;
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<string>
     */
    private function labels(array $values): array
    {
        return array_values(array_map(static fn (mixed $value): string => \is_string($value) ? $value : '', $values));
    }
}
