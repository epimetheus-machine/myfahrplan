<?php

namespace App\Repository;

use App\Entity\Conference;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Conference>
 */
class ConferenceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Conference::class);
    }

    public function findOneBySlug(string $slug): ?Conference
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    /**
     * Newest conferences first; conferences without dates last.
     *
     * @return list<Conference>
     */
    public function findAllOrdered(): array
    {
        /** @var list<Conference> $conferences */
        $conferences = $this->createQueryBuilder('c')
            ->addSelect('CASE WHEN c.startDate IS NULL THEN 1 ELSE 0 END AS HIDDEN withoutDate')
            ->orderBy('withoutDate', 'ASC')
            ->addOrderBy('c.startDate', 'DESC')
            ->addOrderBy('c.title', 'ASC')
            ->getQuery()
            ->getResult();

        return $conferences;
    }

    /**
     * Conferences with dates that end on this day or later, in order of
     * their start.
     *
     * @return list<Conference>
     */
    public function findNotEndedBefore(\DateTimeImmutable $day): array
    {
        /** @var list<Conference> $conferences */
        $conferences = $this->createQueryBuilder('c')
            ->where('c.startDate IS NOT NULL')
            ->andWhere('COALESCE(c.endDate, c.startDate) >= :day')
            ->setParameter('day', $day->format('Y-m-d'))
            ->orderBy('c.startDate', 'ASC')
            ->addOrderBy('c.title', 'ASC')
            ->getQuery()
            ->getResult();

        return $conferences;
    }

    /**
     * Conferences whose automatic import is due.
     *
     * @return list<Conference>
     */
    public function findDueForImport(\DateTimeImmutable $now): array
    {
        /** @var list<Conference> $candidates */
        $candidates = $this->createQueryBuilder('c')
            ->where('c.active = true')
            ->andWhere('c.refreshInterval IS NOT NULL')
            ->getQuery()
            ->getResult();

        return array_values(array_filter($candidates, static fn (Conference $conference): bool => $conference->isImportDue($now)));
    }

    public function isSlugTaken(string $slug, ?Conference $except = null): bool
    {
        $conference = $this->findOneBySlug($slug);

        return null !== $conference && $conference !== $except;
    }
}
