<?php

namespace App\Repository;

use App\Entity\Conference;
use App\Entity\ScheduleImport;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ScheduleImport>
 */
class ScheduleImportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ScheduleImport::class);
    }

    /**
     * @return list<ScheduleImport>
     */
    public function findLatestForConference(Conference $conference, int $limit = 20): array
    {
        /** @var list<ScheduleImport> $imports */
        $imports = $this->createQueryBuilder('i')
            ->where('i.conference = :conference')
            ->setParameter('conference', $conference->getId(), 'uuid')
            ->orderBy('i.startedAt', 'DESC')
            ->addOrderBy('i.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $imports;
    }

    /**
     * The latest import of each conference, indexed by conference id.
     *
     * @return array<string, ScheduleImport>
     */
    public function findLatestPerConference(): array
    {
        /** @var list<ScheduleImport> $imports */
        $imports = $this->createQueryBuilder('i')
            ->where('i.startedAt = (SELECT MAX(i2.startedAt) FROM '.ScheduleImport::class.' i2 WHERE i2.conference = i.conference)')
            ->orderBy('i.id', 'ASC')
            ->getQuery()
            ->getResult();

        $latest = [];
        foreach ($imports as $import) {
            $latest[$import->getConference()->getId()->toRfc4122()] = $import;
        }

        return $latest;
    }
}
